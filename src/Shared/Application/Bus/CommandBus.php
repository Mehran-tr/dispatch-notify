<?php

declare(strict_types=1);

namespace App\Shared\Application\Bus;

interface CommandBus
{
    /**
     * Runs the command's handler inside one transaction and returns what the handler returned.
     * Domain exceptions thrown by the handler are re-thrown unwrapped.
     */
    public function dispatch(object $command): mixed;
}
