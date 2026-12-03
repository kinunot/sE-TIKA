<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Feedback;
use App\Models\KnowledgeQuestion;
use App\Models\Module;
use App\Models\Scenario;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class SearchController extends Controller
{
    public function __invoke(Request $request)
    {
        $query = trim((string) $request->query('q', ''));
        Validator::make(['q' => $query], [
            'q' => ['required', 'string', 'min:2', 'max:100'],
        ])->validate();

        $pattern = '%'.$query.'%';

        return [
            'trainees' => User::query()
                ->where('role', 'trainee')
                ->where(fn ($builder) => $builder
                    ->where('name', 'like', $pattern)
                    ->orWhere('email', 'like', $pattern))
                ->orderBy('name')
                ->limit(5)
                ->get(['id', 'name', 'email'])
                ->map(fn ($user) => [
                    'id' => $user->id,
                    'title' => $user->name,
                    'description' => $user->email,
                    'url' => '/admin/users/'.$user->id,
                ]),
            'scenarios' => Scenario::query()
                ->with('module:id,title')
                ->where(fn ($builder) => $builder
                    ->where('title', 'like', $pattern)
                    ->orWhere('slug', 'like', $pattern))
                ->orderBy('title')
                ->limit(5)
                ->get(['id', 'module_id', 'title', 'slug'])
                ->map(fn ($scenario) => [
                    'id' => $scenario->id,
                    'title' => $scenario->title,
                    'description' => $scenario->module?->title ?? 'Unassigned module',
                    'url' => '/admin/scenarios/'.$scenario->id.'/edit',
                ]),
            'modules' => Module::query()
                ->where(fn ($builder) => $builder
                    ->where('title', 'like', $pattern)
                    ->orWhere('slug', 'like', $pattern))
                ->orderBy('sort')
                ->limit(5)
                ->get(['id', 'title'])
                ->map(fn ($module) => [
                    'id' => $module->id,
                    'title' => $module->title,
                    'description' => 'Training module',
                    'url' => '/admin/scenarios/modules/'.$module->id,
                ]),
            'knowledge_questions' => KnowledgeQuestion::query()
                ->where('question', 'like', $pattern)
                ->orderBy('id')
                ->limit(5)
                ->get(['id', 'question'])
                ->map(fn ($question) => [
                    'id' => $question->id,
                    'title' => $question->question,
                    'description' => 'Knowledge question',
                    'url' => '/admin/knowledge?search='.urlencode($query),
                ]),
            'feedback' => Feedback::query()
                ->where(fn ($builder) => $builder
                    ->where('category', 'like', $pattern)
                    ->orWhere('message', 'like', $pattern))
                ->latest('created_at')
                ->limit(5)
                ->get(['id', 'category', 'message'])
                ->map(fn ($feedback) => [
                    'id' => $feedback->id,
                    'title' => ucfirst($feedback->category).' feedback',
                    'description' => mb_substr(trim(preg_replace('/\s+/', ' ', strip_tags($feedback->message)) ?? ''), 0, 100),
                    'url' => '/admin/feedback/'.$feedback->id,
                ]),
        ];
    }
}
