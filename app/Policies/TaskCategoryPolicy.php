<?php

namespace App\Policies;

use App\Models\Account;
use App\Models\Permission;
use App\Models\TaskCategory;

/**
 * Admin, Managers, and Supervisors maintain the category master. "Lainnya", and deleting a category that tasks
 * use, are system maintenance reserved for an Admin.
 */
class TaskCategoryPolicy
{
    public function viewAny(Account $user): bool
    {
        return $user->is_active && $user->hasPermission(Permission::TASK_CATEGORY_MANAGE);
    }

    public function view(Account $user): bool
    {
        return $this->viewAny($user);
    }

    public function create(Account $user): bool
    {
        return $this->viewAny($user);
    }

    /**
     * Also covers activating and deactivating.
     */
    public function update(Account $user, TaskCategory $category): bool
    {
        return $this->viewAny($user) && ($user->isAdmin() || ! $category->isOther());
    }

    public function delete(Account $user, TaskCategory $category): bool
    {
        return $this->update($user, $category) && ($user->isAdmin() || ! $category->isUsed());
    }
}
