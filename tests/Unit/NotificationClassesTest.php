<?php

namespace Tests\Unit;

use App\Channels\BotChannel;
use App\Models\Division;
use App\Notifications\BaseNotification;
use App\Notifications\React\TicketReaction;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use PHPUnit\Framework\Attributes\Test;
use ReflectionClass;
use Tests\TestCase;

class NotificationClassesTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return list<class-string>
     */
    private function notificationClasses(): array
    {
        $classes = [];

        foreach (glob(app_path('Notifications/*/*.php')) as $file) {
            $class = 'App\\Notifications\\' . basename(dirname($file)) . '\\' . basename($file, '.php');

            if (! new ReflectionClass($class)->isAbstract()) {
                $classes[] = $class;
            }
        }

        return $classes;
    }

    #[Test]
    public function every_notification_is_queued_and_extends_the_base_class(): void
    {
        $classes = $this->notificationClasses();

        $this->assertNotEmpty($classes);

        foreach ($classes as $class) {
            if ($class === TicketReaction::class) {
                continue;
            }

            $this->assertTrue(is_subclass_of($class, BaseNotification::class), "{$class} should extend BaseNotification");
            $this->assertTrue(is_subclass_of($class, ShouldQueue::class), "{$class} should be queued");
        }
    }

    #[Test]
    public function the_base_notification_delivers_through_the_bot_channel(): void
    {
        $notification = new class extends BaseNotification {};

        $this->assertSame([BotChannel::class], $notification->via(new AnonymousNotifiable));
    }

    #[Test]
    public function division_notifications_start_from_the_divisions_title_and_logo(): void
    {
        $division = Division::factory()->create(['name' => 'Test Division', 'abbreviation' => 'tst']);

        $notification = new class extends BaseNotification
        {
            public function toBot($notifiable): array
            {
                return $this->divisionMessage($notifiable)->target('officers')->message('Hello')->send();
            }
        };

        $embed = $notification->toBot($division)['body']['embeds'][0];

        $this->assertSame('Test Division Division', $embed['author']['name']);
        $this->assertSame($division->getLogoPath(), $embed['thumbnail']['url']);
    }
}
