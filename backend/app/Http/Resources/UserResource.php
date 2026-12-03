<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $initials = collect(preg_split('/\s+/', trim($this->name)))
            ->take(2)
            ->map(fn ($part) => mb_strtoupper(mb_substr($part, 0, 1)))
            ->implode('');

        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'role' => $this->role,
            'is_active' => (bool) $this->is_active,
            'initials' => $initials,
            'privacy_consented_at' => $this->privacy_consented_at,
            'privacy_notice_version' => $this->privacy_notice_version,
            'locale' => $this->locale,
            'must_change_password' => (bool) $this->must_change_password,
        ];
    }
}
