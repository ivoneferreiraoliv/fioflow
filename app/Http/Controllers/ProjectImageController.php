<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\ProjectImage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class ProjectImageController extends Controller
{
    public function store(Request $request, Project $project)
    {
        abort_unless($project->user_id === $request->user()->id, 404);
        $file = $request->validate(['image' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120']])['image'];
        $path = $file->store("project-references/{$request->user()->id}/{$project->id}", 'local');
        $image = $project->images()->create(['path' => $path, 'original_name' => basename($file->getClientOriginalName()), 'mime_type' => $file->getMimeType(), 'byte_size' => $file->getSize()]);

        return response()->json(['id' => $image->id, 'url' => route('projects.images.show', [$project, $image])], 201);
    }

    public function show(Request $request, Project $project, ProjectImage $image)
    {
        abort_unless($project->user_id === $request->user()->id, 404);
        abort_unless($image->project_id === $project->id, 404);
        abort_unless(Storage::disk('local')->exists($image->path), 404);

        return Storage::disk('local')->response($image->path, $image->original_name, ['Content-Type' => $image->mime_type, 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, max-age=300']);
    }

    public function destroy(Request $request, Project $project, ProjectImage $image)
    {
        abort_unless($project->user_id === $request->user()->id, 404);
        abort_unless($image->project_id === $project->id, 404);
        Storage::disk('local')->delete($image->path);
        $image->delete();

        return response()->json(['ok' => true]);
    }
}
