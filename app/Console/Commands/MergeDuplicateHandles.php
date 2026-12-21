<?php

namespace App\Console\Commands;

use App\Models\Handle;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

#[Signature('tracker:merge-duplicate-handles
                            {--apply : Merge the duplicates. Without this the command only reports}')]
#[Description('Report, and optionally merge, handle types whose labels differ only by case or spacing')]
class MergeDuplicateHandles extends BaseCommand
{
    public function handle(): int
    {
        $groups = $this->duplicateGroups();

        if ($groups->isEmpty()) {
            $this->info('No duplicate handle types found.');

            return self::SUCCESS;
        }

        $plans = $groups->map(fn (Collection $group) => $this->plan($group));

        $this->table(
            ['Keep', 'Merge away', 'Members', 'Divisions', 'Applications', 'Status'],
            $plans->flatMap(fn (array $plan) => $plan['duplicates']->map(fn (array $duplicate) => [
                "#{$plan['keep']->id} {$plan['keep']->label}",
                "#{$duplicate['handle']->id} {$duplicate['handle']->label}",
                $duplicate['members'],
                $duplicate['divisions'],
                $duplicate['applications'],
                $plan['conflict'] ?? 'ready',
            ]))->values(),
        );

        $ready = $plans->whereNull('conflict');

        if (! $this->option('apply')) {
            $this->info("Dry run: nothing was written. {$ready->count()} of {$plans->count()} groups can be merged with --apply.");

            return self::SUCCESS;
        }

        $ready->each(fn (array $plan) => DB::transaction(fn () => $this->merge($plan)));

        $this->info("Merged {$ready->count()} of {$plans->count()} groups.");

        return self::SUCCESS;
    }

    private function duplicateGroups(): Collection
    {
        return Handle::query()
            ->orderBy('id')
            ->get()
            ->groupBy(fn (Handle $handle) => mb_strtolower(trim($handle->label)))
            ->filter(fn (Collection $group) => $group->count() > 1)
            ->values();
    }

    private function plan(Collection $group): array
    {
        $usage = $group->mapWithKeys(fn (Handle $handle) => [$handle->id => [
            'handle'       => $handle,
            'members'      => DB::table('handle_member')->where('handle_id', $handle->id)->count(),
            'divisions'    => DB::table('division_handle')->where('handle_id', $handle->id)->count(),
            'applications' => DB::table('division_applications')->where('handle_id', $handle->id)->count(),
        ]]);

        $keep = $usage
            ->sortBy([
                fn (array $a, array $b) => ($b['members'] + $b['divisions'] + $b['applications']) <=> ($a['members'] + $a['divisions'] + $a['applications']),
                fn (array $a, array $b) => $a['handle']->id <=> $b['handle']->id,
            ])
            ->first()['handle'];

        return [
            'keep'       => $keep,
            'duplicates' => $usage->reject(fn (array $row) => $row['handle']->is($keep))->values(),
            'conflict'   => $this->conflict($group, $keep),
        ];
    }

    private function conflict(Collection $group, Handle $keep): ?string
    {
        $differs = $group->contains(fn (Handle $handle) => ($handle->regex ?? '') !== ($keep->regex ?? ''));

        return $differs ? 'validation regex differs, review by hand' : null;
    }

    private function merge(array $plan): void
    {
        $keep = $plan['keep'];

        foreach ($plan['duplicates'] as $duplicate) {
            $id = $duplicate['handle']->id;

            $this->moveMemberHandles($id, $keep->id);

            DB::table('division_handle')
                ->where('handle_id', $id)
                ->whereIn('division_id', DB::table('division_handle')->where('handle_id', $keep->id)->select('division_id'))
                ->delete();
            DB::table('division_handle')->where('handle_id', $id)->update(['handle_id' => $keep->id]);

            DB::table('division_applications')->where('handle_id', $id)->update(['handle_id' => $keep->id]);

            $duplicate['handle']->delete();
        }

        $this->logInfo("Merged {$plan['duplicates']->count()} duplicate handle types into #{$keep->id} {$keep->label}.");
    }

    private function moveMemberHandles(int $from, int $to): void
    {
        $membersWithPrimary = DB::table('handle_member')->where('handle_id', $to)->where('primary', true)->pluck('member_id');

        DB::table('handle_member')
            ->where('handle_id', $from)
            ->whereIn('member_id', $membersWithPrimary)
            ->update(['primary' => false]);

        DB::table('handle_member')->where('handle_id', $from)->update(['handle_id' => $to]);
    }
}
