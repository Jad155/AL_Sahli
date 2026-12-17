<?php

namespace Tests\Unit;

use App\Support\SearchNormalizer;
use PHPUnit\Framework\TestCase;

class SearchNormalizerTest extends TestCase
{
    public function test_unifies_arabic_letters_digits_and_symbols(): void
    {
        $this->assertSame('اسبرين 500 ملغ', SearchNormalizer::normalize('أسْبرين ٥٠٠ ملغ'));
        $this->assertSame('شراب للكحه', SearchNormalizer::normalize('شراب للكحة'));
        $this->assertSame('p 00012', SearchNormalizer::normalize('P-00012'));
        $this->assertSame('مستشفي', SearchNormalizer::normalize('مستشفى'));
    }

    public function test_index_keeps_word_with_and_without_article(): void
    {
        $this->assertSame('الباراسيتامول باراسيتامول 500', SearchNormalizer::forIndex('الباراسيتامول', '500'));
        // "ال" بأول كلمة قصيرة بتضل متل ما هي
        $this->assertSame('الم', SearchNormalizer::forIndex('ألم'));
    }

    public function test_query_words_drop_article(): void
    {
        $this->assertSame(['باراسيتامول', '500'], SearchNormalizer::words('الباراسيتامول 500'));
        $this->assertSame([], SearchNormalizer::words('  - '));
    }
}
