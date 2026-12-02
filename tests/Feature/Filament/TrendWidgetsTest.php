<?php

namespace Tests\Feature\Filament;

use App\Filament\Admin\Widgets\ClanActivityTrendsWidget;
use App\Filament\Mod\Widgets\ActivityTrendsWidget;
use App\Models\Census;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Tests\Traits\CreatesDivisions;
use Tests\Traits\CreatesMembers;

class TrendWidgetsTest extends TestCase
{
    use CreatesDivisions;
    use CreatesMembers;
    use RefreshDatabase;

    private function chartData($component): array
    {
        return (fn () => $this->getData())->call($component->instance());
    }

    #[Test]
    public function the_division_widget_charts_the_users_division(): void
    {
        Filament::setCurrentPanel('mod');
        $division = $this->createActiveDivision();
        $officer  = $this->createOfficer($division);
        $other    = $this->createActiveDivision();

        Census::factory()->create(['division_id' => $division->id, 'count' => 100, 'weekly_voice_count' => 40, 'created_at' => '2026-11-01']);
        Census::factory()->create(['division_id' => $division->id, 'count' => 110, 'weekly_voice_count' => 45, 'created_at' => '2026-11-08']);
        Census::factory()->create(['division_id' => $other->id, 'count' => 999, 'weekly_voice_count' => 999, 'created_at' => '2026-11-08']);

        $this->actingAs($officer);

        $component = Livewire::test(ActivityTrendsWidget::class);
        $data      = $this->chartData($component);

        $this->assertSame('Activity Trends (Last 30 Days)', $component->instance()->getHeading());
        $this->assertSame(['Nov 1', 'Nov 8'], $data['labels']);
        $this->assertSame('Population', $data['datasets'][0]['label']);
        $this->assertEquals([100, 110], $data['datasets'][0]['data']);
        $this->assertSame('Weekly Voice', $data['datasets'][1]['label']);
        $this->assertEquals([40, 45], $data['datasets'][1]['data']);

        $component->set('filter', '365');
        $this->assertSame('Activity Trends (Last 1 Year)', $component->instance()->getHeading());
        $component->set('filter', '90');
        $this->assertSame('Activity Trends (Last 90 Days)', $component->instance()->getHeading());
    }

    #[Test]
    public function the_clan_widget_totals_every_active_division_by_day(): void
    {
        Filament::setCurrentPanel('admin');
        $first  = $this->createActiveDivision();
        $second = $this->createActiveDivision();
        $this->createMember(['division_id' => $first->id]);
        $this->createMember(['division_id' => $second->id]);

        Census::factory()->create(['division_id' => $first->id, 'count' => 100, 'weekly_voice_count' => 40, 'created_at' => '2026-11-01 05:00:00']);
        Census::factory()->create(['division_id' => $second->id, 'count' => 50, 'weekly_voice_count' => 10, 'created_at' => '2026-11-01 06:00:00']);
        Census::factory()->create(['division_id' => $first->id, 'count' => 120, 'weekly_voice_count' => 60, 'created_at' => '2026-11-08 05:00:00']);

        $this->actingAs($this->createAdmin());

        $component = Livewire::test(ClanActivityTrendsWidget::class);
        $data      = $this->chartData($component);

        $this->assertSame('Clan Activity Trends (Last 30 Days)', $component->instance()->getHeading());
        $this->assertSame(['Nov 1', 'Nov 8'], $data['labels']);
        $this->assertSame('Total Population', $data['datasets'][0]['label']);
        $this->assertEquals([150, 120], $data['datasets'][0]['data']);
        $this->assertSame('Weekly Voice', $data['datasets'][1]['label']);
        $this->assertEquals([50, 60], $data['datasets'][1]['data']);
    }

    #[Test]
    public function both_widgets_share_the_same_chart_options_and_filters(): void
    {
        Filament::setCurrentPanel('admin');
        $this->actingAs($this->createAdmin());

        $mod   = Livewire::test(ActivityTrendsWidget::class)->instance();
        $admin = Livewire::test(ClanActivityTrendsWidget::class)->instance();

        foreach (['getFilters', 'getOptions', 'getType'] as $method) {
            $this->assertSame(
                (fn () => $this->{$method}())->call($mod),
                (fn () => $this->{$method}())->call($admin),
            );
        }

        $this->assertSame('line', (fn () => $this->getType())->call($mod));
        $this->assertSame(['30' => '30 Days', '90' => '90 Days', '365' => '1 Year'], (fn () => $this->getFilters())->call($mod));
    }
}
