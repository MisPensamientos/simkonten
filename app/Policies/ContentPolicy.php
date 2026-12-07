<?php

namespace App\Policies;

use App\Models\Content;
use App\Models\User;

class ContentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && ($user->isAdmin() || $user->isUser());
    }

    public function view(User $user, Content $content): bool
    {
        return $user->is_active && ($this->isAdmin($user) || $this->owns($user, $content));
    }

    public function create(User $user): bool
    {
        return $user->is_active && $user->isUser();
    }

    public function update(User $user, Content $content): bool
    {
        if (! $this->view($user, $content)) {
            return false;
        }

        if ($content->status === Content::STATUS_SUBMITTED) {
            return false;
        }

        return $this->isAdmin($user) || ($this->owns($user, $content) && $content->isEditable());
    }

    public function delete(User $user, Content $content): bool
    {
        return $this->isAdmin($user) || ($this->owns($user, $content) && $content->isEditable());
    }

    public function viewFiles(User $user, Content $content): bool
    {
        return $this->view($user, $content);
    }

    public function uploadFile(User $user, Content $content): bool
    {
        if (! $this->view($user, $content)) {
            return false;
        }

        if ($content->status === Content::STATUS_SUBMITTED) {
            return false;
        }

        return $this->isAdmin($user)
            ? in_array($content->status, [Content::STATUS_DRAFT, Content::STATUS_REVISION, Content::STATUS_APPROVED], true)
            : $this->owns($user, $content) && $content->isEditable();
    }

    public function deleteFile(User $user, Content $content): bool
    {
        return $this->uploadFile($user, $content);
    }

    public function viewSchedule(User $user, Content $content): bool
    {
        return $this->view($user, $content);
    }

    public function reschedule(User $user, Content $content): bool
    {
        return $this->isAdmin($user)
            && in_array($content->status, [Content::STATUS_DRAFT, Content::STATUS_REVISION, Content::STATUS_APPROVED], true);
    }

    public function viewPublications(User $user, Content $content): bool
    {
        return $this->view($user, $content);
    }

    public function publish(User $user, Content $content): bool
    {
        return $this->isAdmin($user)
            && in_array($content->status, [Content::STATUS_APPROVED, Content::STATUS_PUBLISHED], true);
    }

    public function viewMetrics(User $user, Content $content): bool
    {
        return $this->view($user, $content);
    }

    public function recordMetrics(User $user, Content $content): bool
    {
        return $this->isAdmin($user) && $this->view($user, $content);
    }

    public function submit(User $user, Content $content): bool
    {
        return $this->view($user, $content)
            && $content->isEditable()
            && ($this->isAdmin($user) || $this->owns($user, $content));
    }

    public function review(User $user, Content $content): bool
    {
        return $this->isAdmin($user) && $content->status === Content::STATUS_SUBMITTED;
    }

    private function isAdmin(User $user): bool
    {
        return $user->is_active && $user->isAdmin();
    }

    private function owns(User $user, Content $content): bool
    {
        return $content->isOwnedBy($user);
    }
}
