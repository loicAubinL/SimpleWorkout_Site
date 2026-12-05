<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Http\Resources\WorkoutSplitResource;
use App\Models\WorkoutSplit;
use App\Http\Requests\EnregistrerWorkoutSplitApiRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

class WorkoutSplitController extends Controller
{
    public function index()
    {
        $workoutSplits = WorkoutSplit::query()
            ->with('user:id,name')
            ->where('is_public', true)
            ->latest()
            ->paginate(10);

        return WorkoutSplitResource::collection($workoutSplits);
    }

    public function show(WorkoutSplit $workoutSplit): WorkoutSplitResource
    {
        abort_if(! $workoutSplit->is_public, 404);

        return new WorkoutSplitResource($workoutSplit->load('user:id,name'));
    }

    public function store(EnregistrerWorkoutSplitApiRequest $request)
    {
        $workoutSplit = $request->user()->workoutSplits()->create($request->validated());

        return (new WorkoutSplitResource($workoutSplit->load('user:id,name')))
            ->response()
            ->setStatusCode(201);
    }

    public function update(EnregistrerWorkoutSplitApiRequest $request, WorkoutSplit $workoutSplit): WorkoutSplitResource
    {
        $workoutSplit->update($request->validated());

        return new WorkoutSplitResource($workoutSplit->load('user:id,name'));
    }

    public function destroy(WorkoutSplit $workoutSplit)
    {
        Gate::authorize('delete', $workoutSplit);
        $ancienFichier = $workoutSplit->program_path;

        $workoutSplit->delete();

        if ($ancienFichier) {
            Storage::disk('public')->delete($ancienFichier);
        }

        return response()->noContent();
    }
}
