<?php

namespace Ombabush\StoryStudio\Actions;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Ombabush\StoryStudio\Models\Page;
use Ombabush\StoryStudio\Models\Story;
use Ombabush\StoryStudio\Support\Access;
use Ombabush\StoryStudio\Support\ReaderPayload;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * A published edition for a native shell that reads offline (docs/story-reader MACOS, MAC-01): the very
 * payload the web Reader gets as a guest — the same projection, the same whitelist — with every picture
 * copied beside it and named in a manifest with its size and sha256. No server, no fetch, no account:
 *
 *   <dir>/edition.json   {format, version, story, title, payload: "payload.json", assets: [{path, bytes, sha256, type}]}
 *   <dir>/payload.json   the Reader's config, host = native, image URLs → assets/…
 *   <dir>/assets/…       pictures, nothing else
 *
 * The runtime (HTML shell, CSS, JS) is not per edition; runtime() writes it once for the app bundle.
 * Only a published edition leaves: the guest's view is the whole point.
 */
class ExportNative
{
    public const FORMAT = 'story-reader-native';

    public const VERSION = 1;

    /** Placeholder the native shell replaces with an edition's payload JSON. */
    public const SLOT = '__STORY_PAYLOAD__';

    public function __construct(private ReaderPayload $payloads, private Access $access) {}

    /** @return array{ok: bool, errors: string[], assets: int} */
    public function edition(Story $story, string $dir): array
    {
        if (! $this->access->canRead(null, $story)) {
            return ['ok' => false, 'errors' => ['Only a published edition can be exported for offline reading.'], 'assets' => 0];
        }
        File::ensureDirectoryExists($dir.'/assets');

        $payload = $this->payload($story);
        $assets = [];
        $base = route(config('story-studio.routes.reader.name').'media', ['story' => $story->public_id, 'image' => '__UUID__', 'size' => '__SIZE__']);
        [$head] = explode('__UUID__', $base);
        array_walk_recursive($payload, function (&$value) use ($head, $story, $dir, &$assets) {
            if (! is_string($value) || ! str_starts_with($value, $head)) {
                return;
            }
            $value = $this->copy($story, substr($value, strlen($head)), $dir, $assets) ?? '';
        });

        File::put($dir.'/payload.json', json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        File::put($dir.'/edition.json', json_encode([
            'format' => self::FORMAT,
            'version' => self::VERSION,
            'story' => $story->public_id,
            'title' => $story->title,
            'payload' => 'payload.json',
            'payloadSha256' => hash_file('sha256', $dir.'/payload.json'),
            'assets' => array_values($assets),
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

        return ['ok' => true, 'errors' => [], 'assets' => count($assets)];
    }

    /** The shared runtime: reader.html (payload slot), story-studio.css/js. Alpine is the shell's to bundle. */
    public function runtime(Story $story, string $dir): void
    {
        File::ensureDirectoryExists($dir);
        $payload = $this->payload($story);
        // The template is every edition's: it is drawn for a blank one, so no title of this one stays in it.
        $html = view('story-studio::native.shell', [
            'payload' => $payload, 'story' => (new Story)->forceFill(['title' => '']), 'uid' => 'ssr-native', 'fullscreen' => true,
            'theme' => (string) config('story-studio.theme.default', 'dark'),
        ])->render();
        // The edition's data leaves the template: one slot, filled by the shell for whichever edition it opens.
        $html = preg_replace('#(<script type="application/json" id="ssr-native-data">).*?(</script>)#s', '$1'.self::SLOT.'$2', $html, 1, $n);
        throw_unless($n === 1, \RuntimeException::class, 'reader template has no payload script');
        File::put($dir.'/reader.html', $html);
        foreach (['story-studio.css', 'story-studio.js'] as $file) {
            File::copy(dirname(__DIR__, 2).'/resources/dist/'.$file, $dir.'/'.$file);
        }
    }

    private function payload(Story $story): array
    {
        $request = Request::create('/');
        $request->setLaravelSession(app('session')->driver('array'));
        $window = config('story-studio.reader.initial_window');
        config(['story-studio.reader.initial_window' => PHP_INT_MAX]);
        try {
            $payload = $this->payloads->build($request, $story, null, false);
        } finally {
            config(['story-studio.reader.initial_window' => $window]);
        }
        // Reader state belongs to the shell, never to the edition file (MACOS «Shared-state contract»).
        $payload['host'] = 'native';
        $payload['back'] = null;
        $payload['prefs'] = (object) [];
        $payload['marks'] = [];
        // What the Blade template adds to the config on the web, stated here: the shell fills the slot
        // with this file alone. No URL sync — the shell keeps the position, the address is not the state.
        $payload['syncUrl'] = false;
        $payload['theme'] = (string) config('story-studio.theme.default', 'dark');
        unset($payload['endpoints']);

        return $payload;
    }

    /** "{uuid}/{size}?v=…" → "assets/{uuid}-{size}.{ext}", copying the file once. */
    private function copy(Story $story, string $rest, string $dir, array &$assets): ?string
    {
        if (! preg_match('#^([0-9a-f-]{36})/(display|thumb|original)#', $rest, $m)) {
            return null;
        }
        [, $uuid, $size] = $m;
        $media = config('media-library.media_model', Media::class)::where('uuid', $uuid)
            ->where('model_type', (new Page)->getMorphClass())->where('collection_name', Page::VERSIONS)->first();
        if (! $media || ! Page::where('id', $media->model_id)->where('story_id', $story->id)->exists()) {
            return null;
        }
        $conversion = $size === 'original' || ! $media->hasGeneratedConversion($size) ? '' : $size;
        $disk = Storage::disk($conversion ? ($media->conversions_disk ?: $media->disk) : $media->disk);
        $from = $media->getPathRelativeToRoot($conversion);
        if (! $disk->exists($from)) {
            return null;
        }
        $type = $conversion ? 'image/jpeg' : ($media->mime_type ?: 'application/octet-stream');
        $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'][$type] ?? null;
        if (! $ext) {
            return null;
        }
        $path = "assets/{$uuid}-{$size}.{$ext}";
        if (! isset($assets[$path])) {
            File::put($dir.'/'.$path, $disk->get($from));
            $assets[$path] = ['path' => $path, 'bytes' => filesize($dir.'/'.$path), 'sha256' => hash_file('sha256', $dir.'/'.$path), 'type' => $type];
        }

        return $path;
    }
}
