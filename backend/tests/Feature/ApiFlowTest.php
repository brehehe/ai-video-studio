<?php

namespace Tests\Feature;

use App\Jobs\PlanRevisionJob;
use App\Models\KkArtifact;
use App\Models\KkProject;
use App\Models\KkRevision;
use App\Models\User;
use App\Models\Team;
use App\Services\Kriukarta\KriukartaPaths;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\Concerns\KriukartaTestHelpers;
use Tests\TestCase;

class ApiFlowTest extends TestCase
{
    use RefreshDatabase, KriukartaTestHelpers;

    private array $story = [
        'judul' => 'Payung Hemat Bu Taktik',
        'narasi' => 'Hujan turun di halte. Bu Taktik membuka payung kecil. Nala bertanya, “Bu, kok bagian tengahnya bolong?” Bu Taktik tertawa, “Biar tahu kapan hujannya berhenti!”',
    ];

    public function test_post_episode_requires_two_fields_and_idempotency_returns_same_revision(): void
    {
        [$user, $team] = $this->setUpKriukarta();
        Queue::fake();
        $this->postJson('/studio/kriukarta/episodes', ['judul' => 'x'], ['Idempotency-Key' => 'idem-validation'])->assertStatus(422);
        $this->postJson('/studio/kriukarta/episodes', ['judul' => 'x', 'narasi' => 'y', 'extra' => 'z'], ['Idempotency-Key' => 'idem-extra'])->assertStatus(422);
        $this->postJson('/studio/kriukarta/episodes', ['judul' => '', 'narasi' => ''], ['Idempotency-Key' => 'idem-empty'])->assertStatus(422);
        $this->postJson('/studio/kriukarta/episodes', $this->story)->assertStatus(422); // missing idempotency key
        $this->assertSame(0, KkProject::query()->count());

        $first = $this->postJson('/studio/kriukarta/episodes', $this->story, ['Idempotency-Key' => 'idem-story-b']);
        $first->assertStatus(202)->assertJsonStructure(['project_id', 'revision_id', 'status_url', 'episode_url']);
        $this->assertSame('queued', $first->json('status'));
        $second = $this->postJson('/studio/kriukarta/episodes', $this->story, ['Idempotency-Key' => 'idem-story-b']);
        $second->assertStatus(202);
        $this->assertSame($first->json('revision_id'), $second->json('revision_id'));
        $this->assertSame($first->json('project_id'), $second->json('project_id'));
        $this->assertTrue($second->json('idempotent_replay'));
        $this->assertSame(1, KkProject::query()->count());
        $this->assertSame(1, KkRevision::query()->count());
        Queue::assertPushed(PlanRevisionJob::class, 1);

        $progress = $this->getJson('/studio/kriukarta/revisions/'.$first->json('revision_id').'/progress')->assertOk();
        $this->assertSame('queued', $progress->json('revision.status'));
        $this->assertSame($this->story['judul'], $progress->json('project.title'));

        $this->get('/studio/kriukarta/episodes/'.$first->json('project_id'))->assertOk();
        $this->get('/studio/kriukarta/projects')->assertOk();
        $this->get('/studio/kriukarta')->assertOk();
    }

    public function test_cancel_resume_and_revise_are_idempotent_and_immutable(): void
    {
        [$user, $team] = $this->setUpKriukarta();
        Queue::fake();
        $first = $this->postJson('/studio/kriukarta/episodes', $this->story, ['Idempotency-Key' => 'idem-flow-1'])->assertStatus(202);
        $projectId = $first->json('project_id');
        $revId = $first->json('revision_id');
        $rev = KkRevision::query()->findOrFail($revId);

        $this->postJson("/studio/kriukarta/revisions/{$revId}/cancel")->assertOk()->assertJsonPath('revision.status', 'cancelled');
        $this->postJson("/studio/kriukarta/revisions/{$revId}/cancel")->assertOk()->assertJsonPath('revision.status', 'cancelled');
        $this->postJson("/studio/kriukarta/revisions/{$revId}/resume")->assertOk()->assertJsonPath('revision.status', 'cancelled');

        // simulate waiting planner on a fresh revision
        Queue::fake();
        $rev->forceFill(['status' => 'waiting_planner', 'progress' => 14, 'error_code' => 'OLLAMA_TIMEOUT', 'error_message' => 'timeout', 'finished_at' => now()])->save();
        $this->postJson("/studio/kriukarta/revisions/{$revId}/resume")->assertOk()->assertJsonPath('revision.status', 'queued');
        Queue::assertPushed(PlanRevisionJob::class, 1);

        Queue::fake();
        $newStory = ['judul' => 'Payung Hemat Bu Taktik (Revisi)', 'narasi' => 'Hujan turun di halte. Bu Taktik membuka payung kecil.'];
        $revise = $this->postJson("/studio/kriukarta/revisions/{$revId}/revise", $newStory, ['Idempotency-Key' => 'idem-revise-2']);
        $revise->assertStatus(202);
        $newRev = KkRevision::query()->findOrFail($revise->json('revision_id'));
        $this->assertSame(2, $newRev->revision_no);
        $this->assertSame($projectId, $newRev->project_id);
        $this->assertSame('Hujan turun di halte. Bu Taktik membuka payung kecil.', $newRev->narrative);
        $old = KkRevision::query()->findOrFail($revId);
        $this->assertSame($this->story['judul'], $old->title);
        $this->assertSame($this->story['narasi'], $old->narrative);
        $this->assertSame($newRev->id, KkProject::query()->findOrFail($projectId)->latest_revision_id);
        Queue::assertPushed(PlanRevisionJob::class, 1);

        $replay = $this->postJson("/studio/kriukarta/revisions/{$revId}/revise", $newStory, ['Idempotency-Key' => 'idem-revise-2']);
        $replay->assertStatus(202);
        $this->assertSame($newRev->id, $replay->json('revision_id'));
        $this->assertSame(2, KkRevision::query()->where('project_id', $projectId)->count());
    }

    public function test_privacy_other_user_team_cannot_access_projects_revisions_or_artifacts(): void
    {
        [$userA, $teamA] = $this->setUpKriukarta();
        Queue::fake();
        $res = $this->postJson('/studio/kriukarta/episodes', $this->story, ['Idempotency-Key' => 'idem-privacy'])->assertStatus(202);
        $projectId = $res->json('project_id');
        $revId = $res->json('revision_id');
        $rel = 'teams/test/artifacts/secret.txt';
        $abs = KriukartaPaths::absolutePrivate($rel);
        KriukartaPaths::ensureDir(dirname($abs));
        file_put_contents($abs, 'rahasia proyek A');
        $artifact = KkArtifact::query()->create([
            'team_id' => $teamA->id, 'revision_id' => $revId, 'kind' => 'report', 'private_path' => $rel,
            'checksum' => hash_file('sha256', $abs), 'bytes' => filesize($abs), 'metadata' => ['name' => 'rahasia.txt', 'mime' => 'text/plain'],
        ]);

        // Owner can read text file and download with Range
        $owner = $this->get("/studio/kriukarta/artifacts/{$artifact->id}")->assertOk();
        $this->assertSame('rahasia proyek A', $owner->streamedContent());
        $range = $this->get("/studio/kriukarta/artifacts/{$artifact->id}", ['Range' => 'bytes=0-6'])->assertStatus(206);
        $this->assertSame('rahasia', $range->streamedContent());
        $this->assertStringContainsString('bytes 0-6/', $range->headers->get('Content-Range'));

        // User B in another team gets 404/403 and cannot read anything
        $userB = User::factory()->create();
        $teamB = Team::query()->create(['name' => 'Tim B', 'slug' => 'tim-b-'.Str::random(5)]);
        \App\Models\TeamMember::query()->create(['team_id' => $teamB->id, 'user_id' => $userB->id, 'role' => 'owner']);
        KkProject::query()->create(['team_id' => $teamB->id, 'owner_id' => $userB->id, 'title' => 'Milik B']);
        $this->actingAs($userB);
        $this->get("/studio/kriukarta/episodes/{$projectId}")->assertStatus(404);
        $this->getJson("/studio/kriukarta/revisions/{$revId}/progress")->assertStatus(404);
        $this->postJson("/studio/kriukarta/revisions/{$revId}/cancel")->assertStatus(404);
        $artResp = $this->get("/studio/kriukarta/artifacts/{$artifact->id}");
        $this->assertContains($artResp->status(), [403, 404]);

        auth()->logout();
        $this->get("/studio/kriukarta/artifacts/{$artifact->id}")->assertRedirect('/login');
        $this->getJson("/studio/kriukarta/revisions/{$revId}/progress")->assertStatus(401);
    }

    public function test_progress_endpoint_works_before_voices_are_resolved(): void
    {
        [$user, $team, $catalog] = $this->setUpKriukarta();
        $project = KkProject::query()->create(['team_id' => $team->id, 'owner_id' => $user->id, 'title' => 'Sedang Dirancang']);
        $revision = KkRevision::query()->create([
            'team_id' => $team->id, 'project_id' => $project->id, 'revision_no' => 1, 'title' => 'Sedang Dirancang',
            'narrative' => 'Hujan turun di halte.', 'profile' => [], 'cast_version' => 1, 'catalog_id' => $catalog->id,
            'manifest_hash' => $catalog->manifest_hash, 'hash_input' => hash('sha256', 'progress'), 'status' => 'planning',
            'progress' => 14, 'stage_message' => 'Menyutradarai shot dengan Qwen lokal', 'idempotency_key' => 'progress-'.uniqid(),
        ]);
        \App\Models\KkSegment::query()->create([
            'team_id' => $team->id, 'revision_id' => $revision->id, 'seq' => 0, 'source_start' => 0, 'source_end' => 5,
            'raw_text' => 'Hujan', 'display_text' => 'Hujan', 'spoken_text' => 'Hujan', 'type' => 'narration',
            'speaker' => '-1', 'voice_snapshot' => [], 'status' => 'pending',
        ]);
        $res = $this->getJson("/studio/kriukarta/revisions/{$revision->id}/progress")->assertOk();
        $res->assertJsonPath('revision.status', 'planning');
        $res->assertJsonPath('revision.progress', 14);
        $res->assertJsonPath('segments.0.speaker_name', 'Narator');
        $res->assertJsonPath('segments.0.provider', null);
    }

    public function test_validation_rejects_invalid_narrative_edge_cases(): void
    {
        $this->setUpKriukarta();
        Queue::fake();
        $cases = [
            ['judul' => str_repeat('T', 101), 'narasi' => 'Cerita pendek.'],
            ['judul' => 'Judul', 'narasi' => str_repeat('Narasi panjang ', 500)],
            ['judul' => "Judul\x00rusak", 'narasi' => 'Narasi.'],
        ];
        foreach ($cases as $i => $payload) {
            $this->postJson('/studio/kriukarta/episodes', $payload, ['Idempotency-Key' => 'idem-bad-'.$i])->assertStatus(422);
        }
        $this->assertSame(0, KkRevision::query()->count());
    }
}
