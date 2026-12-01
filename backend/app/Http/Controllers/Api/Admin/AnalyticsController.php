<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Attempt;
use App\Models\KnowledgeResult;
use App\Models\Reflection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AnalyticsController extends Controller
{
    public function __invoke(Request $request)
    {
        $from = $request->query('from');
        $to = $request->query('to');

        $registrations = DB::table('users')
            ->selectRaw('DATE(created_at) as date, COUNT(*) as count')
            ->where('role', 'trainee')
            ->when($from, fn ($query) => $query->whereDate('created_at', '>=', $from))
            ->when($to, fn ($query) => $query->whereDate('created_at', '<=', $to))
            ->groupBy(DB::raw('DATE(created_at)'))
            ->orderBy('date')
            ->get();

        $domainPerformance = DB::table('attempts')
            ->join('scenarios', 'scenarios.id', '=', 'attempts.scenario_id')
            ->join('modules', 'modules.id', '=', 'scenarios.module_id')
            ->selectRaw('modules.title, COUNT(*) as attempts, SUM(CASE WHEN attempts.is_best_practice = 1 THEN 1 ELSE 0 END) as best_practice')
            ->when($from, fn ($query) => $query->whereDate('attempts.created_at', '>=', $from))
            ->when($to, fn ($query) => $query->whereDate('attempts.created_at', '<=', $to))
            ->groupBy('modules.id', 'modules.title')
            ->orderBy('modules.sort')
            ->get()
            ->map(fn ($row) => [
                'domain' => $row->title,
                'attempts' => (int) $row->attempts,
                'best_practice' => (int) $row->best_practice,
                'percent' => $row->attempts ? (int) round($row->best_practice * 100 / $row->attempts) : 0,
            ]);

        $knowledgeQuery = KnowledgeResult::whereNotNull('completed_at')
            ->when($from, fn ($query) => $query->whereDate('completed_at', '>=', $from))
            ->when($to, fn ($query) => $query->whereDate('completed_at', '<=', $to));
        $average = (clone $knowledgeQuery)->get()->avg(fn ($result) => $result->total ? $result->score * 100 / $result->total : 0);

        return [
            'registrations' => $registrations,
            'attempt_completion' => [
                'attempts' => Attempt::query()->when($from, fn ($query) => $query->whereDate('created_at', '>=', $from))->when($to, fn ($query) => $query->whereDate('created_at', '<=', $to))->count(),
                'best_practice' => Attempt::query()->where('is_best_practice', true)->when($from, fn ($query) => $query->whereDate('created_at', '>=', $from))->when($to, fn ($query) => $query->whereDate('created_at', '<=', $to))->count(),
            ],
            'domain_performance' => $domainPerformance,
            'knowledge' => [
                'completed' => (clone $knowledgeQuery)->count(),
                'average_percent' => (int) round($average ?? 0),
            ],
            'recent_attempts' => Attempt::with(['user:id,name', 'scenario.module'])->latest()->limit(10)->get(),
            'pending_reflections' => Reflection::where('reviewed', false)->count(),
        ];
    }
}
