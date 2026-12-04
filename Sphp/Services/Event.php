<?php

namespace Sphp\Services;

class Event
{
    private static $listeners = [];

    // Method to handle events
    public static function handle($event, $callback, $priority = 1)
    {
        self::$listeners[$event][] = ['callback' => $callback, 'priority' => $priority];

        usort(self::$listeners[$event], function ($a, $b) {
            return $b['priority'] - $a['priority'];
        });
    }

    // Method to dispatch events
    public static function dispatch($event, $job = null)
    {
        if ($job instanceof \Sphp\Queue\JobInterface) {
            \Sphp\Queue\Queue::push($job);
        }

        if (isset(self::$listeners[$event]) && count(self::$listeners[$event]) > 0) {
            foreach (self::$listeners[$event] as $listener) {
                call_user_func($listener['callback']);
            }
        }
    }
}
