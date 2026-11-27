<?php

namespace App\Modules\CatSocial\Tests\Unit;

use App\Models\User;
use App\Modules\Cat\Models\Cat;
use App\Modules\CatSocial\Models\SocialCatComment;
use App\Modules\CatSocial\Services\CatAiOverviewService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class CatAiOverviewServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_refresh_for_cat_builds_clean_overview_without_mdash_or_semicolon(): void
    {
        $user = User::factory()->create();
        $cat = Cat::create([
            'unique_code' => 'CAT001',
            'name' => 'Oyen',
            'color_pattern' => 'Oranye Tabby',
        ]);

        SocialCatComment::create([
            'cat_id' => $cat->id,
            'user_id' => $user->id,
            'content' => 'Jam 08.00 pagi ketemu di jok motor TULT. Manja banget, ekor pendek bengkok, tidak pernah nyakar.',
        ]);

        SocialCatComment::create([
            'cat_id' => $cat->id,
            'user_id' => $user->id,
            'content' => 'Sore pukul 16:30 sering main ke kantin TULT. Badannya gemoy dan ramah.',
        ]);

        $overview = app(CatAiOverviewService::class)->refreshForCat($cat);

        $this->assertNotNull($overview);
        $this->assertSame(2, $overview->source_comments_count);
        $this->assertStringNotContainsString('—', $overview->summary_text);
        $this->assertStringNotContainsString('–', $overview->summary_text);
        $this->assertStringNotContainsString(';', $overview->summary_text);
        $this->assertStringContainsString('08.00', (string) $overview->extracted_active_hours);
        $this->assertStringContainsString('16.30', (string) $overview->extracted_active_hours);
        $this->assertNotEmpty($overview->topics);

        $topicLabels = array_column($overview->topics, 'label');
        $this->assertContains('Manja', $topicLabels);
        $this->assertContains('Jok motor', $topicLabels);
    }
}
