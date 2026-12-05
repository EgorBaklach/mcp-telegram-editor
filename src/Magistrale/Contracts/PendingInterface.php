<?php namespace Magistrale\Contracts;

interface PendingInterface
{
    /**
     * Возвращает партию записей, ожидающих обработки.
     *
     * @return array
     */
    public function pending(): array;

    /**
     * Возвращает количество записей, ожидающих обработки.
     *
     * @return int
     */
    public function count(): int;
}
