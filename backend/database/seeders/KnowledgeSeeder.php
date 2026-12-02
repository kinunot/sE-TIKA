<?php

namespace Database\Seeders;

use App\Models\KnowledgeQuestion;
use Illuminate\Database\Seeder;

class KnowledgeSeeder extends Seeder
{
    public function run(bool $overwrite = false): void
    {
        $questions = [
            ['Which statement best describes accountability in policing?',
                'Accountability means you can show what you decided and why, at any time, not only when challenged.',
                ['Avoiding mistakes by never taking risks.', 'Letting supervisors take responsibility for outcomes.', 'Being answerable for your decisions and actions, and keeping records that show them.', 'Explaining your decisions only when a complaint is filed.'], 2],

            ['A submitted report contains an error you have found. What is the right way to fix it?',
                'Corrections must be visible and dated so the record keeps its integrity.',
                ['Overwrite the original so the record looks clean.', 'Add a dated correction that leaves the original visible.', 'Leave it unless someone notices.', 'Ask a colleague to quietly change it.'], 1],

            ['A contractor with a pending renewal offers your unit a free trip. What should you do?',
                'A benefit from someone with a pending decision is a conflict of interest, however it is shared.',
                ['Accept if the whole unit goes together.', 'Accept and declare it afterwards.', 'Decline and report the offer to your supervisor.', 'Accept but pay your own share of the food.'], 2],

            ['When is it appropriate to use your access to the records system?',
                'Every lookup is logged against your name. Access exists for official purposes only.',
                ['When a colleague asks and they are trustworthy.', 'When you are curious about a public figure.', 'When you want to check on a neighbour.', 'Only for an official purpose connected to your duties.'], 3],

            ['You see a well-liked senior colleague cutting corners in a way that could cause harm later. What is the best response?',
                'Seniority and popularity do not change the duty to raise a concern. Facts and the proper channel keep it fair to everyone.',
                ['Wait until a problem occurs.', 'Mention it to other juniors only.', 'Raise it through the proper channel, with facts.', 'Do the same to fit in.'], 2],

            ['How should you treat what you post on personal social media while in the service?',
                'Posts travel beyond their audience and can be linked to your role or a case, whatever the intent.',
                ['It may be read as reflecting the service, so post with that in mind.', 'It is private if the account is private.', 'It is fine as long as no names are used.', 'It only matters while you are in uniform.'], 0],

            ['A supervisor gives you an important instruction verbally. What is a sensible step?',
                'A short written confirmation protects you, the supervisor and the case.',
                ['Assume you remember it correctly.', 'Ask a colleague to confirm what they think was said.', 'Do nothing and wait for it to be repeated.', 'Confirm it in writing with a short dated message.'], 3],

            ['You realise you have made a mistake that affects a case. What should you do first?',
                'Prompt, factual disclosure with a proposed fix protects the case and your credibility.',
                ['Wait to see whether it matters.', 'Tell your supervisor promptly, state the facts, and propose how to correct it.', 'Correct it quietly so no one is bothered.', 'Ask others to share the blame.'], 1],
        ];

        foreach ($questions as $i => [$text, $explanation, $options, $correct]) {
            $seedKey = 'knowledge:'.[
                'accountability',
                'correcting-reports',
                'conflicts-of-interest',
                'records-access',
                'speaking-up',
                'social-media',
                'written-instructions',
                'owning-mistakes',
            ][$i];
            $q = KnowledgeQuestion::where('seed_key', $seedKey)->first()
                ?? KnowledgeQuestion::where('question', $text)->first();

            if (! $q) {
                $q = KnowledgeQuestion::create([
                    'seed_key' => $seedKey,
                    'question' => $text,
                    'explanation' => $explanation,
                    'sort' => $i + 1,
                ]);
            } elseif ($overwrite) {
                $q->update([
                    'seed_key' => $seedKey,
                    'question' => $text,
                    'explanation' => $explanation,
                    'sort' => $i + 1,
                ]);
            }

            foreach ($options as $j => $label) {
                $option = $q->options()->where('sort', $j + 1)->first();
                if ($option) {
                    if ($overwrite) {
                        $option->update(['label' => $label, 'is_correct' => $j === $correct]);
                    }
                } else {
                    $q->options()->create([
                        'sort' => $j + 1,
                        'label' => $label,
                        'is_correct' => $j === $correct,
                    ]);
                }
            }
        }
    }
}
