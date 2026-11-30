<?php namespace Magistrale\Agents;

use Symfony\Component\Process\Process;

class AgyAgent extends AbstractAgent
{
    private string $home = '';

    public function prepare(string $source, ?string $model = null): void
    {
        $this->home = sys_get_temp_dir().'/agy-home-'.$source; $this->fs->remove($this->home); $this->fs->mkdir($this->home.'/.gemini/antigravity-cli');

        foreach($this->options['links'] as $path)
        {
            $target = '/root/'.$path; if($this->fs->exists($target)) $this->fs->symlink($target, $this->home.'/'.$path);
        }

        $this->commands = [$model, $this->home];
    }

    public function cleanup(): void
    {
        if($this->home) $this->fs->remove($this->home);
    }
}
