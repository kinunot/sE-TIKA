<?php

namespace App\Services;

use Illuminate\Http\Request;

class TranslationService
{
    public function locale(Request $request): string
    {
        $queryLocale = strtolower((string) $request->query('lang', ''));
        if (in_array($queryLocale, ['en', 'tl'], true)) {
            return $queryLocale;
        }

        $user = $request->user();
        if ($user && in_array($user->locale, ['en', 'tl'], true)) {
            return $user->locale;
        }

        $preferred = $request->getPreferredLanguage(['en', 'tl', 'fil']);

        return $preferred === 'fil' ? 'tl' : ($preferred ?? 'en');
    }

    public function sourceHash(array $source): string
    {
        return hash('sha256', json_encode($source, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    public function scenario($scenario, string $locale): array
    {
        $translation = null;
        if ($locale === 'tl') {
            $translation = \Illuminate\Support\Facades\DB::table('scenario_translations')
                ->where('scenario_id', $scenario->id)
                ->where('locale', 'tl')
                ->first();
        }

        return [
            'title' => $this->translated($translation->title ?? null, $scenario->title),
            'summary' => $this->translated($translation->summary ?? null, $scenario->summary),
            'situation' => $this->translated($translation->situation ?? null, $scenario->situation),
            'recommended_summary' => $this->translated($translation->recommended_summary ?? null, $scenario->recommended_summary),
        ];
    }

    public function option($option, string $locale): array
    {
        $translation = null;
        if ($locale === 'tl') {
            $translation = \Illuminate\Support\Facades\DB::table('scenario_option_translations')
                ->where('scenario_option_id', $option->id)
                ->where('locale', 'tl')
                ->first();
        }

        return [
            'label' => $this->translated($translation->label ?? null, $option->label),
            'outcome' => $this->translated($translation->outcome ?? null, $option->outcome_text),
            'principle' => $this->translated($translation->principle ?? null, $option->principle),
        ];
    }

    public function module($module, string $locale): array
    {
        $translation = null;
        if ($locale === 'tl') {
            $translation = \Illuminate\Support\Facades\DB::table('module_translations')
                ->where('module_id', $module->id)
                ->where('locale', 'tl')
                ->first();
        }

        return [
            'title' => $this->translated($translation->title ?? null, $module->title),
            'description' => $this->translated($translation->description ?? null, $module->description),
        ];
    }

    public function knowledgeQuestion($question, string $locale): array
    {
        $translation = $locale === 'tl'
            ? \Illuminate\Support\Facades\DB::table('knowledge_question_translations')
                ->where('knowledge_question_id', $question->id)
                ->where('locale', 'tl')
                ->first()
            : null;

        return [
            'question' => $this->translated($translation->question ?? null, $question->question),
            'explanation' => $this->translated($translation->explanation ?? null, $question->explanation),
        ];
    }

    public function knowledgeOption($option, string $locale): array
    {
        $translation = $locale === 'tl'
            ? \Illuminate\Support\Facades\DB::table('knowledge_option_translations')
                ->where('knowledge_option_id', $option->id)
                ->where('locale', 'tl')
                ->first()
            : null;

        return ['label' => $this->translated($translation->label ?? null, $option->label)];
    }

    public function achievement(string $key, string $locale): ?object
    {
        if ($locale !== 'tl') {
            return null;
        }

        return \Illuminate\Support\Facades\DB::table('achievement_translations')
            ->where('achievement_key', $key)
            ->where('locale', 'tl')
            ->first();
    }

    private function translated(?string $translation, ?string $english): ?string
    {
        if ($translation === null || trim($translation) === '') {
            return $english;
        }

        if ($english !== null && mb_strtolower(trim($translation)) === mb_strtolower(trim($english))) {
            return $english;
        }

        return $translation;
    }
}
