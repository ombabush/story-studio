<?php

namespace Ombabush\StoryStudio\Console;

use Illuminate\Console\Command;
use Ombabush\StoryStudio\Actions\ExportNative;
use Ombabush\StoryStudio\Models\Story;

/**
 * A published edition for offline native reading (docs/story-reader MACOS, MAC-01):
 *
 *   story-studio:native <story> <dir>                 edition.json + payload.json + assets/
 *   story-studio:native <story> <dir> --runtime=<dir> also the shared reader runtime for the app bundle
 */
class NativeCommand extends Command
{
    protected $signature = 'story-studio:native {story : public id of a published edition} {dir : empty folder for the edition}
        {--runtime= : also write the reader runtime (reader.html, CSS, JS) here}';

    protected $description = 'Export a published edition (and optionally the reader runtime) for a native offline shell';

    public function handle(ExportNative $export): int
    {
        $story = Story::where('public_id', $this->argument('story'))->first();
        if (! $story) {
            $this->error('No edition '.$this->argument('story').'.');

            return self::FAILURE;
        }
        $result = $export->edition($story, rtrim($this->argument('dir'), '/'));
        foreach ($result['errors'] as $e) {
            $this->error($e);
        }
        if (! $result['ok']) {
            return self::FAILURE;
        }
        $this->info("«{$story->title}» → {$this->argument('dir')} ({$result['assets']} picture(s))");
        if ($runtime = $this->option('runtime')) {
            $export->runtime($story, rtrim($runtime, '/'));
            $this->info("runtime → $runtime");
        }

        return self::SUCCESS;
    }
}
