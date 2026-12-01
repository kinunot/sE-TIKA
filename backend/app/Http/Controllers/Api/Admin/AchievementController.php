<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Certificate;
use App\Models\UserAchievement;

class AchievementController extends Controller
{
    public function index()
    {
        return [
            'achievements' => UserAchievement::with('user:id,name,email')->latest('earned_at')->get(),
            'certificates' => Certificate::with(['user:id,name,email', 'module:id,title,slug'])->latest('earned_at')->get(),
        ];
    }
}
