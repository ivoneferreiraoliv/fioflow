import '../css/app.css';


import fieldError, { focusFirstError } from './Support/fieldErrors';
import FeedbackHost from './Components/FeedbackHost.vue';
import { notify } from './Support/feedback';
import { createInertiaApp, router } from '@inertiajs/vue3';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { createApp, DefineComponent, h, nextTick } from 'vue';
import { ZiggyVue } from '../../vendor/tightenco/ziggy';

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

function showFlash(value: unknown) {
    const flash = value as { success?: string; error?: string } | undefined;
    if (flash?.error) notify(flash.error, true);
    else if (flash?.success) notify(flash.success);
}
router.on('success', event => showFlash(event.detail.page.props.flash));
router.on('error', () => {
    notify('Confira os campos destacados e tente novamente.', true);
    void nextTick(focusFirstError);
});

router.on('invalid', () => {
    notify('Não foi possível concluir a ação. Atualize a página e tente novamente.', true);
    return false;
});
router.on('exception', () => {
    notify('A conexão foi interrompida. Confira sua internet e tente novamente.', true);
    return false;
});

createInertiaApp({
    title: (title) => `${title} - ${appName}`,
    resolve: (name) =>
        resolvePageComponent(
            `./Pages/${name}.vue`,
            import.meta.glob<DefineComponent>('./Pages/**/*.vue'),
        ),
    setup({ el, App, props, plugin }) {
        showFlash(props.initialPage.props.flash);
        createApp({ render: () => [h(App, props), h(FeedbackHost)] })
            .directive('field-error', fieldError)
            .use(plugin)
            .use(ZiggyVue)
            .mount(el);
    },
    progress: {
        color: '#60408C',
    },
});
