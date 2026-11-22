<?php

namespace Database\Seeders;

use App\Models\Faq;
use Illuminate\Database\Seeder;

/**
 * The six entries from the storefront's lib/faq.ts. The storefront shows the
 * first four on the homepage and all of them on the help page, so the order
 * here is editorial.
 */
class FaqSeeder extends Seeder
{
    public function run(): void
    {
        $faqs = [
            [
                'question' => 'Where is the embroidery on the hoodie?',
                'answer' => 'On both sleeves, from the shoulder down to the cuff. The body is left plain so the design stands out.',
            ],
            [
                'question' => 'Are the two sleeves identical?',
                'answer' => 'They mirror each other. On Whispering Crane Bird the two cranes face each other across the body, and on Midnight Bloom the lavender sprays curve in toward the chest.',
            ],
            [
                'question' => 'How do I choose my size?',
                'answer' => '[SIZE GUIDE AND FIT NOTES]',
            ],
            [
                'question' => 'How should I wash it?',
                'answer' => '[CARE INSTRUCTIONS]',
            ],
            [
                'question' => 'How long does delivery take?',
                'answer' => '[DELIVERY TIMES]',
            ],
            [
                'question' => 'Can I return it?',
                'answer' => '[RETURNS POLICY]',
            ],
        ];

        foreach ($faqs as $position => $faq) {
            Faq::query()->updateOrCreate(
                ['question' => $faq['question']],
                ['answer' => $faq['answer'], 'position' => $position, 'is_active' => true],
            );
        }
    }
}
