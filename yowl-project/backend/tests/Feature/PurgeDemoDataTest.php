<?php

namespace Tests\Feature;

use App\Models\Comment;
use App\Models\Review;
use App\Models\Suggestion;
use App\Models\User;
use App\Support\DemoData;
use Database\Seeders\MassCommunitySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * yowl:purge-demo retire les comptes en @yowl.test et tout ce qui s'y
 * rattache, sans toucher aux vrais membres ni à leurs contenus.
 */
class PurgeDemoDataTest extends TestCase
{
    use RefreshDatabase;

    private User $demo;

    private User $vrai;

    private Review $avisDemo;

    private Review $avisReel;

    private Comment $commentaireReel;

    protected function setUp(): void
    {
        parent::setUp();

        Role::findOrCreate('client', 'web');

        $this->demo = User::factory()->create(['username' => 'pixel_camille', 'email' => 'pixel_camille@yowl.test']);
        $this->demo->assignRole('client');
        $this->vrai = User::factory()->create(['username' => 'vrai_membre', 'email' => 'membre@example.com']);
        $this->vrai->assignRole('client');

        $this->avisDemo = Review::factory()->create(['user_id' => $this->demo->id]);
        $this->avisReel = Review::factory()->create(['user_id' => $this->vrai->id, 'nb_like' => 1]);
        $this->commentaireReel = Comment::factory()->create([
            'user_id' => $this->vrai->id,
            'review_id' => $this->avisReel->id,
            'nb_like' => 1,
        ]);

        // La démo a réagi au contenu réel : ses voix doivent disparaître des compteurs.
        DB::table('review_reactions')->insert(['review_id' => $this->avisReel->id, 'user_id' => $this->demo->id, 'reaction' => 'like']);
        DB::table('comment_reactions')->insert(['comment_id' => $this->commentaireReel->id, 'user_id' => $this->demo->id, 'reaction' => 'like']);

        // Un vrai membre a commenté, signalé et suivi la démo.
        Comment::factory()->create(['user_id' => $this->vrai->id, 'review_id' => $this->avisDemo->id]);
        DB::table('reports')->insert([
            'user_id' => $this->vrai->id,
            'reportable_type' => $this->avisDemo->getMorphClass(),
            'reportable_id' => $this->avisDemo->id,
            'reason' => 'spam',
        ]);
        DB::table('follows')->insert([
            'user_id' => $this->vrai->id,
            'followable_type' => $this->demo->getMorphClass(),
            'followable_id' => $this->demo->id,
        ]);
        DB::table('notifications')->insert([
            'id' => (string) Str::uuid(),
            'type' => 'test',
            'notifiable_type' => $this->demo->getMorphClass(),
            'notifiable_id' => $this->demo->id,
            'data' => '{}',
        ]);
        $this->demo->createToken('demo');

        // Une suggestion avec compte, une sans, et une vraie.
        Suggestion::create(['user_id' => $this->demo->id, 'email' => $this->demo->email, 'subject' => Suggestion::SUBJECTS[0], 'message' => 'Avec compte.', 'status' => Suggestion::STATUSES[0]]);
        DB::table('suggestions')->insert(['user_id' => null, 'email' => 'bivouac_awa@yowl.test', 'subject' => Suggestion::SUBJECTS[0], 'message' => 'Sans compte.', 'status' => Suggestion::STATUSES[0]]);
        Suggestion::create(['user_id' => $this->vrai->id, 'email' => $this->vrai->email, 'subject' => Suggestion::SUBJECTS[0], 'message' => 'Vraie.', 'status' => Suggestion::STATUSES[0]]);
    }

    public function test_without_force_it_only_counts(): void
    {
        $this->artisan('yowl:purge-demo')
            ->expectsOutputToContain('Simulation')
            ->assertSuccessful();

        $this->assertDatabaseHas('users', ['id' => $this->demo->id]);
        $this->assertSame(2, DemoData::count()['suggestions']);
        $this->assertSame(1, DemoData::count()['comptes']);
    }

    public function test_force_removes_the_demonstration_set_and_nothing_else(): void
    {
        $this->artisan('yowl:purge-demo', ['--force' => true])->assertSuccessful();

        $this->assertDatabaseMissing('users', ['id' => $this->demo->id]);
        $this->assertDatabaseMissing('reviews', ['id' => $this->avisDemo->id]);
        $this->assertSame(0, DB::table('reports')->count());
        $this->assertSame(0, DB::table('follows')->where('followable_id', $this->demo->id)->count());
        $this->assertSame(0, DB::table('notifications')->count());
        $this->assertSame(0, DB::table('personal_access_tokens')->count());
        $this->assertSame(0, DB::table('model_has_roles')->where('model_id', $this->demo->id)->count());
        $this->assertSame(0, DB::table('suggestions')->where('email', 'like', '%@yowl.test')->count());

        $this->assertDatabaseHas('users', ['id' => $this->vrai->id]);
        $this->assertDatabaseHas('reviews', ['id' => $this->avisReel->id, 'nb_like' => 0]);
        $this->assertDatabaseHas('comments', ['id' => $this->commentaireReel->id, 'nb_like' => 0]);
        $this->assertDatabaseHas('suggestions', ['email' => $this->vrai->email]);
        $this->assertTrue($this->vrai->fresh()->hasRole('client'));
    }

    public function test_the_query_count_does_not_grow_with_demo_reactions(): void
    {
        // Des avis de la démo, réagis par un compte de la démo traité dans un
        // autre lot : ils partent avec leurs auteurs, il n'y a rien à
        // recompter. Les 210 comptes forcent deux lots de 200.
        $lignes = [];
        for ($i = 0; $i < 210; $i++) {
            $lignes[] = ['username' => 'demo'.$i, 'fullname' => 'Demo', 'email' => 'demo'.$i.'@yowl.test', 'password' => 'x', 'birthdate' => '2000-01-01'];
        }
        DB::table('users')->insert($lignes);
        foreach (User::where('email', 'like', 'demo%@yowl.test')->orderByDesc('id')->limit(5)->get() as $auteur) {
            foreach (Review::factory()->count(10)->create(['user_id' => $auteur->id]) as $avis) {
                DB::table('review_reactions')->insert(['review_id' => $avis->id, 'user_id' => $this->demo->id, 'reaction' => 'like']);
            }
        }

        DB::enableQueryLog();
        DemoData::purge();
        $requetes = count(DB::getQueryLog());

        $this->assertSame(0, DemoData::count()['comptes']);
        $this->assertLessThan(40, $requetes, $requetes.' requêtes pour une purge de 211 comptes');
        $this->assertDatabaseHas('reviews', ['id' => $this->avisReel->id, 'nb_like' => 0]);
    }

    public function test_media_option_removes_the_seed_folder_once_nothing_cites_it(): void
    {
        Storage::fake(config('filesystems.media'));
        $disque = Storage::disk(config('filesystems.media'));
        $disque->put('seed/avatars/pixel_camille.jpg', 'x');
        $disque->put('reviews/vraie-photo.jpg', 'x');
        $this->demo->forceFill(['picture' => 'seed/avatars/pixel_camille.jpg'])->save();

        $this->artisan('yowl:purge-demo', ['--force' => true, '--media' => true])->assertSuccessful();

        $this->assertFalse($disque->exists('seed/avatars/pixel_camille.jpg'));
        $this->assertTrue($disque->exists('reviews/vraie-photo.jpg'));
    }

    public function test_media_is_kept_while_a_remaining_review_cites_it(): void
    {
        Storage::fake(config('filesystems.media'));
        $disque = Storage::disk(config('filesystems.media'));
        $disque->put('seed/illu-1.jpg', 'x');
        $this->avisReel->forceFill(['medias' => ['seed/illu-1.jpg']])->save();

        $this->artisan('yowl:purge-demo', ['--force' => true, '--media' => true])
            ->expectsOutputToContain('photos conservées')
            ->assertSuccessful();

        $this->assertTrue($disque->exists('seed/illu-1.jpg'));
    }

    public function test_the_mass_seeder_refuses_to_run_in_production(): void
    {
        $this->app['env'] = 'production';

        $this->expectException(\RuntimeException::class);
        (new MassCommunitySeeder)->run();
    }
}
