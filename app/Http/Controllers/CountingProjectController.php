<?php

namespace App\Http\Controllers;

use App\Models\CountingProject;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CountingProjectController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        return response()->json(['groups' => $request->user()->countingProjects()->with(['project:id,name', 'counters'])->latest()->get()]);
    }

    public function store(Request $request): JsonResponse
    {
        $d = $request->validate(['name' => ['required', 'string', 'max:120'], 'project_id' => ['nullable', 'integer', Rule::exists('projects', 'id')->where('user_id', $request->user()->id)]]);

        return response()->json(['group' => $request->user()->countingProjects()->create($d)->load('counters')], 201);
    }

    public function update(Request $request, CountingProject $group): JsonResponse
    {
        abort_unless($group->user_id === $request->user()->id, 404);
        $d = $request->validate(['name' => ['required', 'string', 'max:120'], 'project_id' => ['nullable', 'integer', Rule::exists('projects', 'id')->where('user_id', $request->user()->id)]]);
        $group->update($d);

        return response()->json(['group' => $group->load('counters')]);
    }

    public function destroy(Request $request, CountingProject $group): JsonResponse
    {
        abort_unless($group->user_id === $request->user()->id, 404);
        $group->delete();

        return response()->json(['ok' => true]);
    }
}
