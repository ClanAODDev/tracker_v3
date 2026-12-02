<?php

namespace Tests\Unit;

use App\Channels\BotChannel;
use App\Notifications\BaseNotification;
use App\Notifications\React\TicketReaction;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\AnonymousNotifiable;
use PHPUnit\Framework\Attributes\Test;
use ReflectionClass;
use Tests\TestCase;

class NotificationClassesTest extends TestCase
{
    /**
     * @return list<class-string>
     */
    private function notificationClasses(): array
    {
        $classes = [];

        foreach (glob(app_path('Notifications/*/*.php')) as $file) {
            $class = 'App\\Notifications\\' . basename(dirname($file)) . '\\' . basename($file, '.php');

            if (! (new ReflectionClass($class))->isAbstract()) {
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
}
