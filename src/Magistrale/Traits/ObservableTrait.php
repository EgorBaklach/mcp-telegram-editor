<?php namespace Magistrale\Traits;

use Magistrale\Contracts\ObserverInterface;

trait ObservableTrait
{
    public protected(set) ?ObserverInterface $observer = null;

    public function setObserver(ObserverInterface $observer): void
    {
        $this->observer = $observer;
    }
}
