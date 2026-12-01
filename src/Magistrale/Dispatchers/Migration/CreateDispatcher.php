<?php namespace Magistrale\Dispatchers\Migration;

class CreateDispatcher extends AbstractDispatcher
{
    public function dispatch(mixed $payload = null): bool
    {
        if(!$payload) return $this->logger->error('Укажите название миграции через --new=ИМЯ_МИГРАЦИИ');

        $slug = (string) $payload |> preg_replace('/(?<!^)[A-Z]/', '_$0', ?) |> strtolower(...) |> preg_replace('/[^a-z0-9_]/', '_', ?); $name = date('Y_m_d_His').'_'.$slug.'.php';

        $this->fs->dumpFile('database/migrations/'.$name, $this->template->render('migration'));

        return $this->logger->info('Миграция успешно создана: database/migrations/'.$name);
    }
}
