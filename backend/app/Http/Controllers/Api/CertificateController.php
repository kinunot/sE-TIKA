<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Module;
use App\Models\UserAchievement;
use Illuminate\Http\Request;

class CertificateController extends Controller
{
    public function __invoke(Request $request, Module $module)
    {
        $row = UserAchievement::where('user_id', $request->user()->id)
            ->where('key', 'cert_' . $module->slug)
            ->first();

        abort_unless($row, 403, 'Certificate not earned yet.');

        return [
            'module' => $module->title,
            'name' => $request->user()->name,
            'date' => $row->earned_at->toDateString(),
        ];
    }
}