<?php

namespace Ombabush\StoryStudio\Tests\Feature;

use Illuminate\Support\Facades\File;
use Ombabush\StoryStudio\Actions\ExportNative;
use Ombabush\StoryStudio\Models\Story;

/**
 * The offline edition for a native shell (MACOS MAC-01): the guest's payload and its pictures, nothing
 * that needs a server, nothing a guest could not see, every file named with its hash.
 */
class NativeExportTest extends FeatureTestCase
{
    private function export(Story $story): string
    {
        $dir = $this->tmp.'/native-'.bin2hex(random_bytes(3));
        $this->artisan('story-studio:native', ['story' => $story->public_id, 'dir' => $dir, '--runtime' => $dir.'-runtime'])->assertSuccessful();

        return $dir;
    }

    public function test_the_edition_is_the_guests_payload_with_local_pictures_and_hashes(): void
    {
        config(['story-studio.reader.interaction' => true]);
        $this->artisan('story-studio:fixture', ['source' => $this->fixturePath(), '--publish' => true])->assertSuccessful();
        $story = Story::sole();
        $this->editor()->updatePage($story->pages()->first(), ['note' => 'private note', 'dialogue' => 'NAME: line']);

        $dir = $this->export($story);
        $edition = json_decode(File::get($dir.'/edition.json'), true);
        $raw = File::get($dir.'/payload.json');
        $payload = json_decode($raw, true);

        $this->assertSame(ExportNative::FORMAT, $edition['format']);
        $this->assertSame(hash('sha256', $raw), $edition['payloadSha256']);
        $this->assertSame('native', $payload['host']);
        $this->assertArrayNotHasKey('endpoints', $payload);
        $this->assertCount(count($payload['manifest']), $payload['pages'], 'every page ships, nothing to fetch');
        $this->assertNotEmpty(array_filter(array_column($payload['pages'], 'interaction')));

        $this->assertStringNotContainsString('http://', $raw);
        $this->assertStringNotContainsString('https://localhost', $raw);
        $this->assertStringNotContainsString('private note', $raw);
        $this->assertStringNotContainsString('NAME: line', $raw);

        $this->assertNotEmpty($edition['assets']);
        foreach ($edition['assets'] as $a) {
            $this->assertMatchesRegularExpression('#^assets/[0-9a-f-]{36}-(display|thumb|original)\.(jpg|png)$#', $a['path']);
            $this->assertSame($a['sha256'], hash_file('sha256', $dir.'/'.$a['path']));
            $this->assertSame($a['bytes'], filesize($dir.'/'.$a['path']));
        }
        $this->assertSame(
            collect($edition['assets'])->pluck('path')->sort()->values()->all(),
            collect(File::files($dir.'/assets'))->map(fn ($f) => 'assets/'.$f->getFilename())->sort()->values()->all(),
            'no file in assets/ the manifest does not name',
        );
        $this->assertStringStartsWith('assets/', $payload['pages'][0]['image']['src']);
    }

    public function test_the_runtime_is_one_template_with_a_payload_slot_and_nothing_from_the_network(): void
    {
        [$story] = $this->edition();
        $runtime = $this->export($story).'-runtime';
        $html = File::get($runtime.'/reader.html');

        $this->assertSame(1, substr_count($html, ExportNative::SLOT));
        $this->assertStringNotContainsString('Тест', $html, 'the template carries no edition');
        $this->assertStringNotContainsString('livewire', $html);
        $this->assertStringNotContainsString('googleapis', $html);
        $this->assertDoesNotMatchRegularExpression('#https?://#', $html, 'no address outside the bundle');
        $this->assertStringContainsString("connect-src 'none'", $html);
        $this->assertFileEquals(dirname(__DIR__, 2).'/resources/dist/story-studio.js', $runtime.'/story-studio.js');
    }

    public function test_an_unpublished_edition_does_not_leave(): void
    {
        [$story] = $this->edition(published: false);

        $this->artisan('story-studio:native', ['story' => $story->public_id, 'dir' => $this->tmp.'/closed'])->assertFailed();
        $this->assertDirectoryDoesNotExist($this->tmp.'/closed');
    }
}
