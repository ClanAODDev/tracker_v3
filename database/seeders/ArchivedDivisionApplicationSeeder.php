<?php

namespace Database\Seeders;

use App\Enums\ApplicationOutcome;
use App\Models\ArchivedDivisionApplication;
use App\Models\Division;
use App\Models\Member;
use Illuminate\Database\Seeder;
use Illuminate\Support\Arr;

class ArchivedDivisionApplicationSeeder extends Seeder
{
    private const array VOLUME_RANGE = [15, 120];

    private const array OUTCOME_WEIGHTS = [
        'recruited' => 55,
        'expired'   => 25,
        'left'      => 12,
        'removed'   => 8,
    ];

    private const array TOPICS = [
        '18 years'      => 'adult',
        '16 years'      => 'adult',
        'your age'      => 'age',
        'honor clan'    => 'honor',
        'member of aod' => 'returning',
        'old name'      => 'returning',
        'interested'    => 'looking',
        'timezone'      => 'timezone',
        'communit'      => 'clan',
        'clan'          => 'clan',
        'server'        => 'server',
        'faction'       => 'faction',
        'primary class' => 'class',
    ];

    private const array ANSWERS = [
        'timezone'  => ['EST, Virginia', 'EST, Florida', 'CST, Texas', 'CST, Illinois', 'MST, Colorado', 'PST, California', 'PST, Washington', 'GMT, England', 'CET, Germany', 'AEST, Australia'],
        'clan'      => ['No, this would be my first.', 'Not right now, I was in a WoW guild a few years ago.', 'A small friend group, nothing formal.', 'Yes, a casual guild for a different game.', 'No, my last one stopped playing.', 'No'],
        'looking'   => ['People to play with regularly.', 'Organized events without mandatory attendance.', 'A friendly group with voice chat.', 'Competitive play with people who want to improve.', 'Somewhere relaxed to play after work.'],
        'adult'     => ['Yes', 'Yes', 'Yes', 'Yes, I am 27', 'Yup', 'I am 34'],
        'age'       => ['19', '22', '25', '28', '31', '34', '40', '47'],
        'honor'     => ['Yes', 'Yes', 'Absolutely', 'Of course', 'Yes, sportsmanship matters to me.'],
        'returning' => ['No', 'No', 'No, first time', 'Yes, a couple of years ago', 'Yes, in Battlefield'],
        'server'    => ['Yes, Zikel', 'Yes, Nezekan', 'No, but I can move', 'Currently on Gilgamesh, happy to transfer', 'Brynhildr'],
        'faction'   => ['Horde', 'Alliance', 'Undecided', 'Whatever the group plays'],
        'class'     => ['Gladiator', 'Ranger', 'Cleric', 'Sorcerer', 'Templar', 'Assassin'],
        'other'     => ['Been playing about two months.', 'A few hundred hours so far.', 'Played since early access.', 'Mostly weekends and evenings.'],
    ];

    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command?->error('Refusing to seed fake applications in production.');

            return;
        }

        ArchivedDivisionApplication::query()->delete();

        Division::active()->withCount('members')->with('applicationFields')->get()
            ->filter(fn (Division $division) => $division->applicationFields->isNotEmpty())
            ->each(function (Division $division) {
                $fields    = $division->applicationFields->toArray();
                $memberIds = Member::where('division_id', $division->id)->pluck('id')->all();
                $volume    = min(max($division->members_count, self::VOLUME_RANGE[0]), self::VOLUME_RANGE[1]);

                foreach (range(1, $volume) as $_) {
                    $this->createApplication($division, $fields, $memberIds);
                }
            });

        $this->command?->info('Seeded ' . ArchivedDivisionApplication::count() . ' archived applications.');
    }

    private function createApplication(Division $division, array $fields, array $memberIds): void
    {
        $outcome   = $this->randomOutcome();
        $submitted = now()->subDays(random_int(31, 365))->subMinutes(random_int(0, 1439));

        ArchivedDivisionApplication::create([
            'division_id'  => $division->id,
            'member_id'    => $outcome === ApplicationOutcome::Recruited && $memberIds ? Arr::random($memberIds) : null,
            'responses'    => array_map(fn (array $field) => $this->responseFor($field), array_values(array_filter($fields, fn (array $field) => ! $field['skip_archive']))),
            'outcome'      => $outcome,
            'submitted_at' => $submitted,
            'closed_at'    => $submitted->copy()->addHours(match ($outcome) {
                ApplicationOutcome::Recruited => random_int(1, 168),
                ApplicationOutcome::Left      => random_int(24, 336),
                ApplicationOutcome::Removed   => random_int(2, 480),
                ApplicationOutcome::Expired   => 720 + random_int(0, 23),
            }),
        ]);
    }

    private function randomOutcome(): ApplicationOutcome
    {
        $roll = random_int(1, array_sum(self::OUTCOME_WEIGHTS));

        foreach (self::OUTCOME_WEIGHTS as $outcome => $weight) {
            if (($roll -= $weight) <= 0) {
                break;
            }
        }

        return ApplicationOutcome::from($outcome);
    }

    private function responseFor(array $field): array
    {
        if (! empty($field['allow_other']) && random_int(1, 100) <= 15) {
            $other = Arr::random(self::ANSWERS['other']);

            return ['label' => $field['label'], 'value' => "Other: {$other}", 'other' => $other];
        }

        return ['label' => $field['label'], 'value' => $this->answerFor($field)];
    }

    private function answerFor(array $field): string|array
    {
        $options = array_column($field['options'] ?? [], 'label');

        if ($options) {
            $choice = in_array('No', $options, true) && random_int(1, 10) > 1 ? $options[0] : Arr::random($options);

            return $field['type'] === 'checkbox' ? [$choice] : $choice;
        }

        $label = strtolower(html_entity_decode(strip_tags($field['label']), ENT_QUOTES | ENT_HTML5));
        $topic = Arr::first(self::TOPICS, fn (string $topic, string $needle) => str_contains($label, $needle), 'other');

        if ($topic === 'clan' && $field['type'] === 'textarea') {
            return Arr::random(self::ANSWERS['clan']) . ' ' . Arr::random(self::ANSWERS['looking']);
        }

        return Arr::random(self::ANSWERS[$topic]);
    }
}
