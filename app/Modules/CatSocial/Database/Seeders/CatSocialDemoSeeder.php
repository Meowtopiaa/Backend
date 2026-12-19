<?php

namespace App\Modules\CatSocial\Database\Seeders;

use App\Models\User;
use App\Modules\Cat\Models\Cat;
use App\Modules\CatSocial\Models\SocialCatComment;
use App\Modules\CatSocial\Models\SocialPost;
use App\Modules\CatSocial\Services\CatAiOverviewService;
use Illuminate\Database\Seeder;

class CatSocialDemoSeeder extends Seeder
{
    public function run(): void
    {
        $student = User::where('email', 'mahasiswa@student.telkomuniversity.ac.id')->first();
        $curator = User::where('email', 'curator@telkomuniversity.ac.id')->first();
        $oyen = Cat::where('name', 'Oyen')->first() ?? Cat::first();

        if (!$student || !$oyen) {
            return;
        }

        if (SocialCatComment::where('cat_id', $oyen->id)->count() === 0) {
            SocialCatComment::create([
                'cat_id' => $oyen->id,
                'user_id' => $student->id,
                'content' => 'Tadi jam 08.00 pagi ketemu lagi tidur di jok motor parkiran TULT. Ekornya pendek bengkok dan manja banget.',
            ]);
            app(CatAiOverviewService::class)->refreshForCat($oyen);
        }

        if (SocialPost::count() === 0) {
            SocialPost::create([
                'user_id' => $student->id,
                'cat_id' => $oyen->id,
                'spot_text' => 'TULT (Landmark Tower)',
                'content' => 'Lagi buru-buru mau UTS eh dicegat di parkiran TULT. Makin gemoy pagi ini tidur di atas jok motor.',
                'is_promoted' => false,
            ]);

            if ($curator) {
                SocialPost::create([
                    'user_id' => $curator->id,
                    'cat_id' => null,
                    'spot_text' => 'Gedung Bangkit (Rektorat)',
                    'content' => 'OPEN COMMUNITY. Yuk gabung jadi relawan Komunitas Pecinta Kucing Tel-U untuk Mahasiswa, Dosen, dan Staf.',
                    'is_promoted' => true,
                ]);
            }
        }
    }
}
