<?php

namespace Sphp\Queue;

interface JobInterface
{
    public function handle(): void;
}
