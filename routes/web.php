<?php

use App\Http\Controllers\CounterController;
use App\Http\Controllers\CountingProjectController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\MaterialController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\PricingController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\ProjectImageController;
use App\Http\Controllers\ProjectStepController;
use App\Http\Controllers\WorkSessionController;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('Welcome', [
        'canLogin' => Route::has('login'),
        'canRegister' => Route::has('register'),
        'laravelVersion' => Application::VERSION,
        'phpVersion' => PHP_VERSION,
    ]);
});

Route::get('/dashboard', function (Request $request) {
    $user = $request->user();
    $activeSession = $user->workSessions()->whereIn('status', ['running', 'paused'])->with('project:id,name')->first();
    $soonProjects = $user->projects()->whereBetween('due_at', [now()->toDateString(), now()->addDays(7)->toDateString()])->whereNotIn('status', ['completed', 'cancelled'])->count();
    $soonOrders = $user->orders()->whereBetween('due_at', [now()->toDateString(), now()->addDays(7)->toDateString()])->whereNotIn('status', ['completed', 'delivered', 'cancelled'])->count();
    $lateProjects = $user->projects()->where('due_at', '<', now()->toDateString())->whereNotIn('status', ['completed', 'cancelled'])->count();
    $lateOrders = $user->orders()->where('due_at', '<', now()->toDateString())->whereNotIn('status', ['completed', 'delivered', 'cancelled'])->count();
    $pendingMaterials = DB::table('project_materials')->join('projects', 'projects.id', '=', 'project_materials.project_id')->where('projects.user_id', $user->id)->whereNotIn('projects.status', ['completed', 'cancelled'])->where('project_materials.available', false)->count();
    $orders = $user->orders()->with(['customer:id,name', 'projects.steps', 'projects.materialLinks'])->whereNotIn('status', ['cancelled', 'delivered'])->latest()->limit(5)->get()->map(function ($order) {
        $projects = $order->projects->whereNotIn('status', ['cancelled']);
        $total = $projects->sum(fn ($p) => $p->steps->count() * $p->quantity);
        $done = $projects->sum(fn ($p) => $p->steps->sum('completed'));
        $order->progress = $total ? round($done / $total * 100, 1) : null;
        $order->blocked = $projects->contains(fn ($p) => $p->materialLinks->contains(fn ($m) => ! $m->available));

        return $order;
    });

    $projects = $user->projects()->with(['order:id,title', 'steps', 'materialLinks', 'images'])->whereIn('status', ['planned', 'in_progress', 'paused'])->latest()->limit(6)->get()->map(function ($project) {
        $project->progress = $project->steps->isEmpty() ? null : round($project->steps->sum('completed') / ($project->steps->count() * $project->quantity) * 100, 1);
        $project->blocked = $project->materialLinks->contains(fn ($link) => ! $link->available);
        $project->reference_image = $project->images->first() ? route('projects.images.show', [$project, $project->images->first()]) : null;
        $project->unsetRelation('images');

        return $project;
    });
    $recordedSeconds = (int) DB::table('work_sessions')->join('projects', 'projects.id', '=', 'work_sessions.project_id')->where('work_sessions.user_id', $user->id)->where('projects.user_id', $user->id)->whereNotIn('projects.status', ['cancelled'])->where('work_sessions.status', 'completed')->sum('work_sessions.duration_seconds');

    return Inertia::render('Dashboard', ['orders' => $orders, 'projects' => $projects, 'stats' => ['orders' => $user->orders()->whereNotIn('status', ['completed', 'delivered', 'cancelled'])->count(), 'projects' => $user->projects()->whereIn('status', ['planned', 'in_progress', 'paused'])->count(), 'due' => $soonProjects + $soonOrders, 'late' => $lateProjects + $lateOrders, 'blocked' => $user->projects()->whereNotIn('status', ['completed', 'cancelled'])->whereHas('materialLinks', fn ($q) => $q->where('available', false))->count(), 'pending_materials' => $pendingMaterials, 'recorded_seconds' => $recordedSeconds, 'active_session' => $activeSession]]);
})->middleware(['auth'])->name('dashboard');

Route::middleware('auth')->group(function () {
    Route::get('/customers', [CustomerController::class, 'index'])->name('customers.index');
    Route::post('/customers', [CustomerController::class, 'store'])->name('customers.store');
    Route::put('/customers/{customer}', [CustomerController::class, 'update'])->name('customers.update');
    Route::delete('/customers/{customer}', [CustomerController::class, 'destroy'])->name('customers.destroy');
    Route::get('/orders', [OrderController::class, 'index'])->name('orders.index');
    Route::post('/orders', [OrderController::class, 'store'])->name('orders.store');
    Route::get('/orders/{order}', [OrderController::class, 'show'])->name('orders.show');
    Route::put('/orders/{order}', [OrderController::class, 'update'])->name('orders.update');
    Route::patch('/orders/{order}/projects/{project}/quantity', [OrderController::class, 'updateProjectQuantity'])->name('orders.projects.quantity');
    Route::delete('/orders/{order}/projects/{project}', [OrderController::class, 'detachProject'])->name('orders.projects.detach');
    Route::post('/orders/{order}/projects', [OrderController::class, 'attachProject'])->name('orders.projects.attach');
    Route::delete('/orders/{order}', [OrderController::class, 'destroy'])->name('orders.destroy');
    Route::get('/projects', [ProjectController::class, 'index'])->name('projects.index');
    Route::post('/projects', [ProjectController::class, 'store'])->name('projects.store');
    Route::get('/projects/{project}', [ProjectController::class, 'show'])->name('projects.show');
    Route::put('/projects/{project}', [ProjectController::class, 'update'])->name('projects.update');
    Route::delete('/projects/{project}', [ProjectController::class, 'destroy'])->name('projects.destroy');
    Route::post('/projects/{project}/images', [ProjectImageController::class, 'store'])->name('projects.images.store');
    Route::get('/projects/{project}/images/{image}', [ProjectImageController::class, 'show'])->name('projects.images.show');
    Route::delete('/projects/{project}/images/{image}', [ProjectImageController::class, 'destroy'])->name('projects.images.destroy');
    Route::get('/studio', function (Request $request) {
        $selected = filter_var($request->query('project_id'), FILTER_VALIDATE_INT) ?: null;
        if ($selected !== null) {
            $selected = $request->user()->projects()->whereKey($selected)->whereNotIn('status', ['cancelled'])->value('id');
        }

        return Inertia::render('Workspace/Studio', ['projects' => $request->user()->projects()->whereNotIn('status', ['cancelled'])->with('steps:id,project_id,name')->get(['id', 'name']), 'selectedProjectId' => $selected]);
    })->name('studio');
    Route::post('/projects/{project}/steps', [ProjectStepController::class, 'store'])->name('projects.steps.store');
    Route::put('/projects/{project}/steps/{step}', [ProjectStepController::class, 'update'])->name('projects.steps.update');
    Route::post('/projects/{project}/steps/{step}/adjust', [ProjectStepController::class, 'adjust'])->name('projects.steps.adjust');
    Route::post('/projects/{project}/steps/reorder', [ProjectStepController::class, 'reorder'])->name('projects.steps.reorder');
    Route::delete('/projects/{project}/steps/{step}', [ProjectStepController::class, 'destroy'])->name('projects.steps.destroy');
    Route::get('/materials', [MaterialController::class, 'index'])->name('materials.index');
    Route::post('/materials', [MaterialController::class, 'store'])->name('materials.store');
    Route::put('/materials/{material}', [MaterialController::class, 'update'])->name('materials.update');
    Route::delete('/materials/{material}', [MaterialController::class, 'destroy'])->name('materials.destroy');
    Route::post('/projects/{project}/materials', [MaterialController::class, 'attach'])->name('projects.materials.attach');
    Route::delete('/projects/{project}/materials/{link}', [MaterialController::class, 'detach'])->name('projects.materials.detach');
    Route::get('/pricing', [PricingController::class, 'page'])->name('pricing');
    Route::get('/pricing/calculations', [PricingController::class, 'index'])->name('pricing.calculations.index');
    Route::post('/pricing/import', [PricingController::class, 'import'])->name('pricing.import');
    Route::post('/pricing/calculations', [PricingController::class, 'store'])->name('pricing.calculations.store');
    Route::put('/pricing/calculations/{calculation}', [PricingController::class, 'update'])->name('pricing.calculations.update');
    Route::get('/studio/sessions', [WorkSessionController::class, 'index'])->name('studio.sessions.index');
    Route::get('/studio/counters', [CountingProjectController::class, 'index'])->name('studio.counters.index');
    Route::post('/studio/counters/groups', [CountingProjectController::class, 'store'])->name('studio.counters.groups.store');
    Route::put('/studio/counters/groups/{group}', [CountingProjectController::class, 'update'])->name('studio.counters.groups.update');
    Route::delete('/studio/counters/groups/{group}', [CountingProjectController::class, 'destroy'])->name('studio.counters.groups.destroy');
    Route::post('/studio/counters/groups/{group}/counters', [CounterController::class, 'store'])->name('studio.counters.store');
    Route::put('/studio/counters/{counter}', [CounterController::class, 'update'])->name('studio.counters.update');
    Route::post('/studio/counters/{counter}/adjust', [CounterController::class, 'adjust'])->name('studio.counters.adjust');
    Route::post('/studio/counters/{counter}/reset', [CounterController::class, 'reset'])->name('studio.counters.reset');
    Route::post('/studio/counters/{counter}/undo', [CounterController::class, 'undo'])->name('studio.counters.undo');
    Route::delete('/studio/counters/{counter}', [CounterController::class, 'destroy'])->name('studio.counters.destroy');
    Route::post('/studio/sessions', [WorkSessionController::class, 'start'])->name('studio.sessions.start');
    Route::post('/studio/sessions/manual', [WorkSessionController::class, 'manual'])->name('studio.sessions.manual');
    Route::post('/studio/sessions/{session}/transition', [WorkSessionController::class, 'transition'])->name('studio.sessions.transition');
    Route::put('/studio/sessions/{session}/duration', [WorkSessionController::class, 'correct'])->name('studio.sessions.correct');
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';
