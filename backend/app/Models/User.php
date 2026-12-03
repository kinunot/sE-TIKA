<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Mail\PasswordResetMail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string $password
 * @property string $role
 * @property Carbon|null $email_verified_at
 * @property Carbon|null $last_login_at
 * @property Carbon|null $admin_notifications_seen_at
 * @property Carbon|null $privacy_consented_at
 * @property string|null $privacy_notice_version
 * @property string|null $locale
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'last_login_at' => 'datetime',
            'privacy_consented_at' => 'datetime',
            'is_active' => 'boolean',
            'must_change_password' => 'boolean',
            'admin_notifications_seen_at' => 'datetime',
        ];
    }

    /**
     * @param  string  $token
     */
    public function sendPasswordResetNotification($token): void
    {
        $baseUrl = rtrim((string) config('app.frontend_url'), '/');
        $url = $baseUrl.'/reset-password?'.http_build_query([
            'token' => $token,
            'email' => $this->email,
        ]);

        Mail::to($this->email)->send(new PasswordResetMail($url));
    }

    public function attempts()
    {
        return $this->hasMany(Attempt::class);
    }

    public function reflections()
    {
        return $this->hasMany(Reflection::class);
    }

    public function achievements()
    {
        return $this->hasMany(UserAchievement::class);
    }
}
