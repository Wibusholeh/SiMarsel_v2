<?php

namespace App\Http\Controllers\Task;

use App\Http\Controllers\Controller;
use App\Http\Requests\Task\TaskCategoryRequest;
use App\Http\Resources\TaskCategoryResource;
use App\Models\TaskCategory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class TaskCategoryController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        return TaskCategoryResource::collection(
            TaskCategory::query()
                ->withExists(['tasks' => fn ($query) => $query->withTrashed()])
                ->orderBy('name')
                ->get(),
        );
    }

    public function show(TaskCategory $category): TaskCategoryResource
    {
        return TaskCategoryResource::make($category);
    }

    public function store(TaskCategoryRequest $request): JsonResponse
    {
        return TaskCategoryResource::make(TaskCategory::create($request->validated()))
            ->additional(['message' => 'Kategori berhasil ditambahkan.'])
            ->response()
            ->setStatusCode(201);
    }

    public function update(TaskCategoryRequest $request, TaskCategory $category): TaskCategoryResource
    {
        $category->update($request->validated());

        return TaskCategoryResource::make($category)->additional(['message' => 'Kategori diperbarui.']);
    }

    public function status(Request $request, TaskCategory $category): TaskCategoryResource
    {
        $category->update($request->validate(
            ['is_active' => ['required', 'boolean']],
            ['is_active.*' => 'Status kategori tidak valid.'],
        ));

        return TaskCategoryResource::make($category)
            ->additional(['message' => $category->is_active ? 'Kategori diaktifkan.' : 'Kategori dinonaktifkan.']);
    }

    /**
     * Soft delete, so tasks keep their category.
     */
    public function destroy(Request $request, TaskCategory $category): JsonResponse
    {
        DB::transaction(function () use ($request, $category) {
            // The policy ran before this lock: a task may have taken the category in between.
            $category = TaskCategory::query()->lockForUpdate()->findOrFail($category->id);
            Gate::authorize('delete', $category);

            $category->update(['deleted_by' => $request->user()->id]);
            $category->delete();
        });

        return response()->json(['message' => 'Kategori dihapus.']);
    }
}
