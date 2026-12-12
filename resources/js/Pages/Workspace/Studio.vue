<script setup lang="ts">
import { failureMessage, showRequestErrors } from '@/Support/fieldErrors';
import ModalPanel from '@/Components/ModalPanel.vue';
import { notify, confirmAction, editValue } from '@/Support/feedback';
import {Head} from '@inertiajs/vue3';import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';import {computed,onMounted,onUnmounted,ref,watch} from 'vue';
import PageHeading from '@/Components/PageHeading.vue';import HelpNote from '@/Components/HelpNote.vue';
type Step={id:number,name:string};type Project={id:number,name:string,steps?:Step[]};type Session={id:number,status:string,started_at:string,running_since:string|null,duration_seconds:number,project?:Project|null,project_id?:number|null,project_step_id?:number|null,step?:Step|null,created_at:string};type Counter={id:number,name:string,value:number};type Group={id:number,name:string,project_id:number|null,project:Project|null,counters:Counter[]};
const props=defineProps<{projects:Project[],selectedProjectId:number|null}>();const groupProject=ref('');const counterQueue=new Map<number,Promise<void>>();const manual=ref({started_at:'',duration_seconds:'',project_id:'',project_step_id:''});const sessions=ref<Session[]>([]);const active=ref<Session|null>(null);const projectId=ref(props.selectedProjectId?String(props.selectedProjectId):'');const secondsNow=ref(Date.now());const error=ref('');const groups=ref<Group[]>([]);const groupName=ref('');const counterNames=ref<Record<number,string>>({});let timer:number|undefined;
const savingCounters = ref<Record<number, boolean>>({});
const stepId = ref('');
const sessionBusy = ref(false);
const correction = ref<Session|null>(null);
const correctionDuration = ref<number|string>('');
const correctionStep = ref('');
let fields: ParentNode | undefined;
const stepsFor = (id: string | number | null | undefined) => props.projects.find(project => String(project.id) === String(id))?.steps ?? [];
watch(projectId, () => { stepId.value = ''; });
watch(() => manual.value.project_id, () => { manual.value.project_step_id = ''; });
const elapsed=computed(()=>!active.value?0:active.value.duration_seconds+(active.value.status==='running'&&active.value.running_since?Math.max(0,Math.floor(secondsNow.value/1000-new Date(active.value.running_since).getTime()/1000)):0));
const clock=(n:number)=>`${String(Math.floor(n/3600)).padStart(2,'0')}:${String(Math.floor(n%3600/60)).padStart(2,'0')}:${String(n%60).padStart(2,'0')}`;
async function api(path:string,method='GET',body?:unknown){error.value='';const token=document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content;const r=await fetch(path,{method,headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':token??''},body:body?JSON.stringify(body):undefined});const data=await r.json().catch(()=>({}));if(method !== 'GET' && fields) showRequestErrors(fields, data.errors);if(!r.ok)throw new Error(failureMessage(r,data,'Não foi possível concluir a ação.'));return data}
async function load(){try{const [s,c]=await Promise.all([api('/studio/sessions'),api('/studio/counters')]);sessions.value=s.sessions;active.value=s.active;groups.value=c.groups}catch(e){error.value=(e as Error).message}}
async function run(action:()=>Promise<unknown>){try{await action();await load()}catch(e){error.value=(e as Error).message}}
async function start(){
    if (sessionBusy.value) return;
    sessionBusy.value = true;
    try {
        await run(() => api('/studio/sessions', 'POST', { project_id: projectId.value || null, project_step_id: stepId.value || null }));
    } finally { sessionBusy.value = false; }
}
async function transition(action: string) {
    if (!active.value || sessionBusy.value) return;
    if (action === 'finish' && !await confirmAction('Finalizar esta sessão e guardar o tempo no histórico?')) return;
    const id = active.value.id;
    sessionBusy.value = true;
    try {
        await run(async () => {
            await api(`/studio/sessions/${id}/transition`, 'POST', { action });
            if (action === 'finish') notify('Sessão finalizada.');
        });
    } finally { sessionBusy.value = false; }
}
function createGroup(event: SubmitEvent){fields=event.currentTarget as HTMLFormElement;run(async()=>{await api('/studio/counters/groups','POST',{name:groupName.value,project_id:groupProject.value||null});groupName.value='';groupProject.value='';notify('Grupo criado.')})}async function renameGroup(g:Group){const name=await editValue('Nome do grupo',g.name);if(name?.trim())run(()=>api(`/studio/counters/groups/${g.id}`,'PUT',{name,project_id:g.project_id}))}
function createCounter(g:Group,event: SubmitEvent){fields=event.currentTarget as HTMLFormElement;const name=counterNames.value[g.id]?.trim();run(async()=>{await api(`/studio/counters/groups/${g.id}/counters`,'POST',{name});counterNames.value[g.id]='';notify('Contador criado.')})}
function correct(session: Session) {
    correction.value = session;
    correctionDuration.value = session.duration_seconds;
    correctionStep.value = String(session.project_step_id ?? '');
}
async function saveCorrection(event: SubmitEvent) {
    if (!correction.value || sessionBusy.value) return;
    fields = event.currentTarget as HTMLFormElement;
    sessionBusy.value = true;
    try {
        await api(`/studio/sessions/${correction.value.id}/duration`, 'PUT', { duration_seconds: correctionDuration.value, project_step_id: correctionStep.value || null });
        correction.value = null;
        notify('Sessão corrigida.');
        await load();
    } catch (exception) { notify((exception as Error).message, true); }
    finally { sessionBusy.value = false; fields = undefined; }
}
function addManual(event: SubmitEvent){fields=event.currentTarget as HTMLFormElement;run(async()=>{await api('/studio/sessions/manual','POST',{...manual.value,duration_seconds:manual.value.duration_seconds,project_id:manual.value.project_id||null,project_step_id:manual.value.project_step_id||null});manual.value={started_at:'',duration_seconds:'',project_id:'',project_step_id:''};notify('Sessão registrada no histórico.')})}
function counterAction(counter: Counter, action: () => Promise<unknown>) {
    const prior = counterQueue.get(counter.id) ?? Promise.resolve();
    savingCounters.value[counter.id] = true;
    const next = prior.then(async () => {
        await action();
        await load();
    }).catch(exception => {
        error.value = (exception as Error).message;
        notify(error.value, true);
    }).finally(() => {
        if (counterQueue.get(counter.id) === next) {
            counterQueue.delete(counter.id);
            delete savingCounters.value[counter.id];
        }
    });
    counterQueue.set(counter.id, next);
    return next;
}function adjust(c:Counter,delta:number){counterAction(c,()=>api(`/studio/counters/${c.id}/adjust`,'POST',{delta}))}function undo(c:Counter){counterAction(c,()=>api(`/studio/counters/${c.id}/undo`,'POST'))}async function correctCounter(c:Counter){const value=await editValue('Novo valor inteiro',String(c.value));if(value!==null&&/^\d+$/.test(value))counterAction(c,()=>api(`/studio/counters/${c.id}`,'PUT',{value:Number(value)}))}
async function ask(message:string){return await confirmAction(message)}async function reset(c:Counter){if(await ask(`Reiniciar “${c.name}”?`))counterAction(c,()=>api(`/studio/counters/${c.id}/reset`,'POST'))}async function removeCounter(c:Counter){if(await ask(`Remover “${c.name}”?`))counterAction(c,()=>api(`/studio/counters/${c.id}`,'DELETE'))}async function rename(c:Counter){const name=await editValue('Nome do contador',c.name);if(name?.trim())counterAction(c,()=>api(`/studio/counters/${c.id}`,'PUT',{name}))}
const sessionStatus=(status:string)=>({running:'Em andamento',paused:'Pausada',completed:'Finalizada'}[status]??status);
onMounted(()=>{load();timer=window.setInterval(()=>secondsNow.value=Date.now(),1000)});onUnmounted(()=>{if(timer)clearInterval(timer)});
</script>
<template><Head title="Estúdio"/><AuthenticatedLayout><main class="mx-auto max-w-7xl space-y-6 px-4 py-8 sm:px-6 lg:px-8"><PageHeading title="Seu espaço de produção" description="Conte pontos e carreiras ou marque o tempo de uma sessão. As ferramentas funcionam com projeto ou de forma independente." eyebrow="Mãos à obra"/><HelpNote tone="sage"><p>Escolha um projeto se quiser vincular o tempo a uma criação. O cronômetro é guardado no servidor e continua mesmo quando você sai da página; pause quando parar e finalize quando concluir.</p><p class="mt-2">Contadores salvam cada alteração. Você pode usar vários grupos sem associá-los a projetos.</p></HelpNote><div class="mx-auto max-w-6xl space-y-6"><section class="grid gap-5 lg:grid-cols-[.9fr_1.1fr]"><div class="rounded-3xl bg-[#252329] p-7 text-[#F8F5EF] sm:p-9"><p class="text-sm uppercase tracking-widest text-[#D4C3EF]">Tempo de trabalho</p><p class="my-7 text-center font-mono text-5xl tabular-nums sm:text-6xl">{{clock(elapsed)}}</p><p class="text-center text-sm text-white/70">{{active?.project?.name||'Sessão independente'}}<span v-if="active?.step"> · {{active.step.name}}</span> · {{active?.status==='paused'?'Pausada':active?.status==='running'?'Em andamento':'Pronta para começar'}}</p><label v-if="!active" class="mt-5 block text-sm">Vincular a projeto (opcional)<select v-model="projectId" class="mt-2 w-full rounded-xl border-0 bg-white/10 text-white"><option value="" class="text-stone-900">Sessão independente</option><option v-for="p in props.projects" :key="p.id" :value="p.id" class="text-stone-900">{{p.name}}</option></select></label><label v-if="!active && projectId" class="mt-3 block text-sm">Etapa (opcional)<select v-model="stepId" data-field="project_step_id" class="mt-1 w-full rounded-xl border-stone-300 text-[#252329]"><option value="">Sem etapa</option><option v-for="step in stepsFor(projectId)" :key="step.id" :value="step.id">{{ step.name }}</option></select></label><div class="mt-6 flex justify-center gap-3"><button v-if="!active" :disabled="sessionBusy" @click="start" class="min-h-12 rounded-xl bg-[#D4C3EF] px-6 py-3 font-semibold text-[#252329]">Iniciar</button><template v-else><button v-if="active.status==='running'" :disabled="sessionBusy" @click="transition('pause')" class="min-h-12 rounded-xl bg-[#F8F5EF] px-5 py-3 font-semibold text-[#252329]">Pausar</button><button v-if="active.status==='paused'" :disabled="sessionBusy" @click="transition('resume')" class="min-h-12 rounded-xl bg-[#D4C3EF] px-5 py-3 font-semibold text-[#252329]">Retomar</button><button :disabled="sessionBusy" @click="transition('finish')" class="min-h-12 rounded-xl border border-white/40 px-5 py-3">Finalizar</button></template></div></div><div class="space-y-4"><form novalidate @submit.prevent="createGroup" class="grid gap-2 rounded-2xl bg-white p-4 shadow-sm sm:grid-cols-[1fr_1fr_auto]"><input v-model="groupName" data-field="name" required placeholder="Ex.: Passadeira, Amigurumi" aria-label="Nome do grupo" class="min-w-0 rounded-xl border-stone-300"><select v-model="groupProject" aria-label="Projeto do grupo" class="min-w-0 rounded-xl border-stone-300"><option value="">Grupo independente</option><option v-for="p in props.projects" :key="p.id" :value="p.id">{{p.name}}</option></select><button class="min-h-11 rounded-xl bg-[#252329] px-4 font-medium text-white">Novo grupo</button></form><article v-for="g in groups" :key="g.id" class="rounded-2xl bg-[#EEE6FA] p-5 shadow-sm"><div class="flex items-center justify-between"><div><button @click="renameGroup(g)" class="font-semibold underline decoration-dotted">{{g.name}}</button><p class="text-xs text-stone-500">{{g.project?.name||'Contagem independente'}}</p></div><button @click="async () => { await ask('Remover este grupo e seus contadores?')&&run(()=>api(`/studio/counters/groups/${g.id}`,'DELETE')) }" class="rounded-lg px-3 py-2 text-sm text-red-800">Remover grupo</button></div><div v-for="c in g.counters" :key="c.id" class="mt-3 rounded-2xl bg-white/80 p-4"><div class="flex items-center justify-between"><button @click="rename(c)" class="text-sm font-medium underline decoration-dotted">{{c.name}}</button><div class="flex flex-wrap justify-end gap-1"><button @click="correctCounter(c)" class="rounded-lg bg-white px-3 py-2 text-sm">Corrigir</button><button @click="undo(c)" class="rounded-lg bg-white px-3 py-2 text-sm">Desfazer</button><button @click="reset(c)" class="rounded-lg bg-white px-3 py-2 text-sm">Zerar</button><button @click="removeCounter(c)" class="rounded-lg bg-white px-3 py-2 text-sm text-red-800" aria-label="Remover contador">×</button></div></div><div class="mt-3 grid grid-cols-[64px_1fr_64px] items-center gap-4"><button :disabled="c.value===0" @click="adjust(c,-1)" class="h-16 rounded-2xl bg-white text-3xl disabled:opacity-40" aria-label="Diminuir contador">−</button><output role="status" aria-live="polite" aria-atomic="true" class="text-center text-4xl font-semibold tabular-nums">{{c.value}}<span v-if="savingCounters[c.id]" class="block text-xs font-normal">Salvando…</span></output><button @click="adjust(c,1)" class="h-16 rounded-2xl bg-[#D4C3EF] text-3xl" aria-label="Aumentar contador">+</button></div></div><form novalidate @submit.prevent="createCounter(g, $event)" class="mt-4 flex gap-2"><input v-model="counterNames[g.id]" data-field="name" required placeholder="Novo contador" aria-label="Nome do contador" class="min-w-0 flex-1 rounded-xl border-stone-300 text-sm"><button class="rounded-xl border border-stone-300 px-4 text-sm">Adicionar</button></form></article><p v-if="!groups.length" class="rounded-2xl bg-white p-5 text-sm text-stone-600">Crie um grupo para acompanhar carreiras, peças, voltas ou testes de ponto.</p></div></section><p v-if="error" role="alert" class="rounded-xl bg-red-100 p-3 text-sm text-red-900">{{error}}</p><section class="rounded-2xl bg-white p-6 shadow-sm"><h2 class="text-lg font-semibold">Histórico de trabalho</h2><form novalidate @submit.prevent="addManual" class="mt-4 grid gap-3 rounded-xl bg-stone-50 p-4 sm:grid-cols-2 lg:grid-cols-4"><label class="text-xs">Início da sessão<input v-model="manual.started_at" data-field="started_at" required type="datetime-local" class="mt-1 w-full rounded-lg border-stone-300 text-sm"></label><label class="text-xs">Duração (segundos)<input v-model="manual.duration_seconds" data-field="duration_seconds" required type="number" min="1" class="mt-1 w-full rounded-lg border-stone-300 text-sm"></label><label class="text-xs">Projeto (opcional)<select v-model="manual.project_id" class="mt-1 w-full rounded-lg border-stone-300 text-sm"><option value="">Sessão independente</option><option v-for="p in props.projects" :key="p.id" :value="String(p.id)">{{p.name}}</option></select></label><label v-if="manual.project_id" class="mt-3 block text-sm">Etapa (opcional)<select v-model="manual.project_step_id" data-field="project_step_id" class="mt-1 w-full rounded-xl border-stone-300 text-[#252329]"><option value="">Sem etapa</option><option v-for="step in stepsFor(manual.project_id)" :key="step.id" :value="step.id">{{ step.name }}</option></select></label><button class="self-end rounded-xl bg-[#252329] px-4 py-3 text-sm text-white">Registrar sessão anterior</button></form><p v-if="!sessions.length" class="mt-3 text-sm text-stone-600">Suas sessões finalizadas vão aparecer aqui.</p><article v-for="s in sessions" :key="s.id" class="mt-4 flex items-center justify-between gap-3 border-b border-stone-100 pb-4"><div><p class="font-medium">{{s.project?.name||'Sessão independente'}}<span v-if="s.step"> · {{s.step.name}}</span></p><p class="text-sm text-stone-600">{{new Date(s.created_at).toLocaleDateString('pt-BR',{timeZone:'America/Fortaleza'})}} · {{clock(s.duration_seconds)}} · {{sessionStatus(s.status)}}</p></div><button v-if="s.status==='completed'" @click="correct(s)" class="rounded-lg px-3 py-2 text-sm hover:bg-stone-100">Corrigir</button></article></section></div><ModalPanel :model-value="Boolean(correction)" title="Corrigir sessão" @update:model-value="correction = null">
    <form novalidate class="space-y-4" @submit.prevent="saveCorrection">
        <label class="block">Duração em segundos<input v-model="correctionDuration" data-field="duration_seconds" type="number" min="0" class="block w-full rounded-xl border-stone-300"></label>
        <label v-if="correction?.project_id" class="block">Etapa (opcional)<select v-model="correctionStep" data-field="project_step_id" class="block w-full rounded-xl border-stone-300">
            <option value="">Sem etapa</option><option v-for="step in stepsFor(correction.project_id)" :key="step.id" :value="step.id">{{ step.name }}</option>
        </select></label>
        <button :disabled="sessionBusy" class="rounded-xl bg-[#60408C] px-4 py-3 text-white">{{ sessionBusy ? 'Salvando…' : 'Salvar correção' }}</button>
    </form>
</ModalPanel></main></AuthenticatedLayout></template>
