<?php

namespace Tests\Feature;

use App\Models\KkAsset;
use App\Models\KkCatalog;
use App\Models\KkCharacter;
use App\Services\Kriukarta\AssetCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\KriukartaTestHelpers;
use Tests\TestCase;

class AssetCatalogTest extends TestCase
{
    use RefreshDatabase, KriukartaTestHelpers;

    public function test_catalog_audit_and_idempotent_import(): void
    {
        [$user, $team] = $this->setUpKriukarta();
        $catalog = app(AssetCatalog::class);
        $check = $catalog->check();
        $this->assertTrue($check['ok'], json_encode($check['errors'] ?? []));
        $this->assertSame(6979, $check['checks']['files_total']['actual']);
        $this->assertSame(25, $check['checks']['people']['actual']);
        $this->assertSame(5, $check['checks']['pets']['actual']);
        $this->assertSame(324, $check['checks']['backgrounds']['actual']);
        $this->assertSame(350, $check['checks']['properties']['actual']);
        $this->assertSame(50, $check['checks']['effects']['actual']);
        $this->assertSame(200, $check['checks']['audio_non_episode']['actual']);

        // remove helper's placeholder catalog row and import real one
        KkCatalog::query()->where('team_id', $team->id)->delete();
        $result = $catalog->import();
        $this->assertSame(6979, $result['assets']);
        $this->assertSame(30, $result['characters']);
        $this->assertSame(6979, KkAsset::query()->count());
        $this->assertSame(30, KkCharacter::query()->count());
        $this->assertSame(350, KkAsset::query()->where('kind', 'property')->where('variant', 'png')->count());
        $this->assertSame(24, KkAsset::query()->where('kind', 'character_ekspresi')->where('logical_id', 'like', 'jebri-kilat/%')->where('variant', 'png')->count());
        $this->assertSame(1, KkAsset::query()->where('relative_path', 'manifest.json')->count());

        $again = $catalog->import();
        $this->assertSame($result['catalog_id'], $again['catalog_id']);
        $this->assertSame(6979, KkAsset::query()->count());
        $this->assertSame(30, KkCharacter::query()->count());
        $this->assertSame(1, KkCatalog::query()->where('team_id', $team->id)->count());

        $summary = $catalog->summary($team->id);
        $this->assertSame(6979, $summary['counts']['total']);
        $this->assertSame(25, $summary['logical']['people']);
        $this->assertSame(5, $summary['logical']['pets']);
        $this->assertSame(350, $summary['logical']['props']);
        $this->assertSame(50, $summary['logical']['effects']);
        $this->assertSame(324, $summary['logical']['backgrounds']);

        $page = $this->get('/studio/kriukarta/admin/assets?q=payung');
        $page->assertOk();
        $page->assertSee('payung-kecil', false);
        $this->postJson('/studio/kriukarta/admin/assets/reindex')->assertOk()->assertJsonPath('ok', true);
    }
}
