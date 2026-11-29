<?php

namespace App\Services;

use App\Models\User;
use App\Models\UserNotification;
use InvalidArgumentException;

class UserNotificationService
{
    public function create(
        User $user,
        string $type,
        string $reference,
        string $title,
        string $body,
        string $link,
    ): void {
        if (! in_array($type, [
            'certificate_earned',
            'milestone_reached',
            'knowledge_high_score',
            'privacy_notice_updated',
        ], true)) {
            throw new InvalidArgumentException('Unsupported notification type.');
        }

        if (! $this->isAllowedLink($link)) {
            throw new InvalidArgumentException('Notification links must be approved internal paths.');
        }

        $now = now();
        UserNotification::query()->insertOrIgnore([
            'user_id' => $user->id,
            'type' => $type,
            'reference' => $reference,
            'title' => $title,
            'body' => $body,
            'link' => $link,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function notifyPrivacyNoticeIfOutdated(User $user): void
    {
        $version = (string) config('privacy.notice_version');
        $storedVersion = $user->privacy_notice_version;

        if ($storedVersion !== null && version_compare($storedVersion, $version, '>=')) {
            return;
        }

        $this->create(
            $user,
            'privacy_notice_updated',
            $version,
            'Privacy notice updated',
            'Please review the updated privacy notice.',
            '/settings',
        );
    }

    private function isAllowedLink(string $link): bool
    {
        if (in_array($link, ['/achievements', '/knowledge', '/settings', '/records', '/training'], true)) {
            return true;
        }

        return preg_match('#\A/training/[a-z0-9]+(?:-[a-z0-9]+)*\z#', $link) === 1;
    }
}
