<?php

namespace App\Modules\CatSocial\Services;

use App\Modules\Cat\Models\Cat;
use App\Modules\CatSocial\Models\SocialCatAiOverview;
use App\Modules\CatSocial\Models\SocialCatComment;

class CatAiOverviewService
{
    /**
     * Aturan topik Google Maps-style chips untuk mengekstrak frekuensi ulasan & filter di UI.
     */
    private const TOPIC_RULES = [
        ['label' => 'Manja', 'terms' => ['manja', 'ramah', 'dielus', 'mengikuti', 'suka dekat']],
        ['label' => 'Jok motor', 'terms' => ['jok motor', 'motor', 'parkiran']],
        ['label' => 'Ekor pendek', 'terms' => ['ekor', 'bengkok']],
        ['label' => 'Kantin', 'terms' => ['kantin', 'makan', 'lauk']],
        ['label' => 'Gemoy', 'terms' => ['gemoy', 'gemuk', 'gendut', 'bulat']],
        ['label' => 'Kalem', 'terms' => ['kalem', 'tenang', 'anteng']],
        ['label' => 'Pemalu', 'terms' => ['pemalu', 'kaget', 'takut']],
        ['label' => 'Jinak', 'terms' => ['jinak', 'tidak nyakar', 'tidak pernah mencakar']],
        ['label' => 'Steril', 'terms' => ['steril', 'ear-tip', 'eartip']],
        ['label' => 'Selasar', 'terms' => ['selasar', 'koridor', 'gku']],
        ['label' => 'Taman', 'terms' => ['taman', 'bangku', 'fit']],
        ['label' => 'Asrama', 'terms' => ['asrama', 'lobi']],
    ];

    /**
     * Perbarui AI Overview untuk kucing berdasarkan ulasan level atas.
     * Menjamin hasil ringkasan bebas M-dash ('—', '–') dan bebas titik koma (';').
     */
    public function refreshForCat(Cat $cat): ?SocialCatAiOverview
    {
        $comments = SocialCatComment::query()
            ->where('cat_id', $cat->id)
            ->whereNull('parent_id')
            ->orderByDesc('created_at')
            ->pluck('content')
            ->all();

        if (count($comments) === 0 && empty($cat->description)) {
            return null;
        }

        $joinedLower = mb_strtolower(implode(' ', $comments));

        // 1. Hitung frekuensi topic chips
        $topics = [];
        foreach (self::TOPIC_RULES as $rule) {
            $count = 0;
            foreach ($comments as $comment) {
                $cLower = mb_strtolower($comment);
                foreach ($rule['terms'] as $term) {
                    if (str_contains($cLower, $term)) {
                        $count++;
                        break;
                    }
                }
            }
            if ($count > 0) {
                $topics[] = [
                    'label' => $rule['label'],
                    'count' => $count,
                    'terms' => $rule['terms'],
                ];
            }
        }
        usort($topics, fn (array $a, array $b) => $b['count'] <=> $a['count']);
        $topics = array_slice($topics, 0, 5);

        // 2. Ekstrak Ciri Fisik
        $traits = [];
        if ($cat->color_pattern) {
            $traits[] = 'pola ' . mb_strtolower($cat->color_pattern);
        }
        $traitPatterns = [
            'ekor pendek bengkok' => '/ekor.*(pendek|bengkok)|bengkok.*ekor/i',
            'badan gemoy' => '/\b(gemoy|gemuk|gendut|bulat)\b/i',
            'telinga ear-tip steril' => '/\b(steril|ear-?tip)\b/i',
            'bulu tebal lembut' => '/\b(tebal|lebat|halus)\b/i',
        ];
        foreach ($traitPatterns as $label => $regex) {
            if (preg_match($regex, $joinedLower)) {
                $traits[] = $label;
            }
        }
        $traits = array_values(array_unique($traits));
        $traitsText = count($traits) > 0
            ? ucfirst(implode(', ', array_slice($traits, 0, 4)))
            : 'Ciri fisik sesuai foto profil katalog';

        // 3. Ekstrak Kebiasaan
        $habits = [];
        $habitPatterns = [
            'ramah dan manja ke mahasiswa' => '/\b(manja|ramah|dielus)\b/i',
            'jinak dan tidak mencakar' => '/\b(jinak|tidak.*nyakar|tidak pernah mencakar)\b/i',
            'kalem dan suka tidur' => '/\b(kalem|tenang|anteng|tidur)\b/i',
            'sering tidur di atas jok motor' => '/jok motor|di atas motor/i',
            'mendekat ke mahasiswa di kantin' => '/\b(kantin|makan)\b/i',
            'agak pemalu jika didekati mendadak' => '/\b(pemalu|kaget)\b/i',
        ];
        foreach ($habitPatterns as $label => $regex) {
            if (preg_match($regex, $joinedLower)) {
                $habits[] = $label;
            }
        }
        $habits = array_values(array_unique($habits));
        $habitsText = count($habits) > 0
            ? ucfirst(implode(', ', array_slice($habits, 0, 4)))
            : 'Kebiasaan umum kucing kampus yang tenang';

        // 4. Ekstrak Jam Aktif
        preg_match_all('/\b([01]?\d|2[0-3])[.:]([0-5]\d)\b/', $joinedLower, $hourMatches, PREG_SET_ORDER);
        $hours = [];
        foreach ($hourMatches as $hm) {
            $hourNormalized = sprintf('%02d.%s', (int) $hm[1], $hm[2]);
            if (!in_array($hourNormalized, $hours, true)) {
                $hours[] = $hourNormalized;
            }
        }
        $activeHoursText = count($hours) > 0
            ? 'Sering terlihat sekitar pukul ' . implode(', ', array_slice($hours, 0, 3))
            : 'Aktif terutama pada pagi dan sore hari saat jam kuliah';

        // 5. Bangun Ringkasan Natural ala Google Maps Review AI Overview (bebas M-dash & titik koma)
        if (count($comments) > 0) {
            $summary = sprintf(
                'Mahasiswa yang mengulas %s menyoroti %s. Kucing ini dikenal %s, dan %s.',
                $cat->name,
                mb_strtolower($traitsText),
                mb_strtolower($habitsText),
                mb_strtolower($activeHoursText)
            );
        } else {
            $summary = sprintf(
                '%s dikenal dengan %s dan biasa beraktivitas di sekitar area kampus.',
                $cat->name,
                mb_strtolower($traitsText)
            );
        }

        $summary = $this->sanitizeProse($summary);

        return SocialCatAiOverview::updateOrCreate(
            ['cat_id' => $cat->id],
            [
                'summary_text' => $summary,
                'extracted_traits' => $this->sanitizeProse($traitsText),
                'extracted_habits' => $this->sanitizeProse($habitsText),
                'extracted_active_hours' => $this->sanitizeProse($activeHoursText),
                'topics' => $topics,
                'source_comments_count' => count($comments),
            ]
        );
    }

    private function sanitizeProse(string $text): string
    {
        return trim(str_replace(['—', '–', ';'], [', ', ', ', ', '], $text));
    }
}
