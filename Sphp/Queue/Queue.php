<?php

namespace Sphp\Queue;

use InvalidArgumentException;
use ReflectionClass;
use Sphp\Core\Database;

class Queue
{
    private JobModel $jobs;

    public function __construct(?Database $db = null)
    {
        $this->jobs = new JobModel($db);
    }

    public static function push(
        JobInterface $job,
        string $queue = 'default',
        int $delay = 0,
        ?Database $db = null,
    ): void {
        (new self($db))->enqueue($job, $queue, $delay);
    }

    public function enqueue(JobInterface $job, string $queue = 'default', int $delay = 0): void
    {
        $payload = json_encode([
            'job' => $job::class,
            'data' => self::extractData($job),
        ], JSON_THROW_ON_ERROR);

        $this->jobs->performCreate([
            'queue' => $queue,
            'payload' => $payload,
            'attempts' => 0,
            'reserved_at' => null,
            'available_at' => time() + max(0, $delay),
        ]);
    }

    private static function extractData(JobInterface $job): array
    {
        $ref = new ReflectionClass($job);
        $ctor = $ref->getConstructor();
        if (!$ctor) {
            return [];
        }

        $data = [];
        foreach ($ctor->getParameters() as $param) {
            $name = $param->getName();
            if ($ref->hasProperty($name)) {
                $prop = $ref->getProperty($name);
                if ($prop->isInitialized($job)) {
                    $data[$name] = $prop->getValue($job);
                    continue;
                }
            }

            if (!$param->isOptional()) {
                throw new InvalidArgumentException(
                    'Job [' . $job::class . "] constructor parameter [\${$name}] must have a matching property to be queued."
                );
            }
        }

        return $data;
    }
}
