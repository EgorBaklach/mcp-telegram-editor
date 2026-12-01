<?php namespace Magistrale\Traits;

use Magistrale\Contracts\CallbackInterface;

trait OperableTrait
{
    public protected(set) CallbackInterface $callback;

    public function setCallback(CallbackInterface $callback): void
    {
        $this->callback = $callback;
    }
}
