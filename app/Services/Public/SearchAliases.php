<?php

namespace App\Services\Public;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * Curated transliteration aliases for public search (REQ H03, L "Search and cross-links").
 *
 * Each group lists spellings that mean the same thing. A query token matching any member
 * expands to every member, so "puja" finds "pooja" and "anjaneya" finds "hanuman".
 */
class SearchAliases
{
    /**
     * @var list<list<string>>
     */
    public const GROUPS = [
        ['pooja', 'puja', 'pujas', 'poojas', 'poojai'],
        ['vastu', 'vasthu', 'vaastu', 'vaasthu'],
        ['hanuman', 'anjaneya', 'anjaneyaswamy', 'maruti', 'maruthi', 'hanumanji'],
        ['shiva', 'siva', 'shiv', 'mahadeva', 'eshwara', 'eswara', 'ishvara', 'shankara'],
        ['vishnu', 'narayana', 'perumal'],
        ['venkateswara', 'venkateshwara', 'balaji', 'srinivasa', 'venkatesa', 'govinda'],
        ['ganesha', 'ganesh', 'ganapati', 'ganapathi', 'vinayaka', 'vigneshwara', 'vighneshwara'],
        ['lakshmi', 'laxmi', 'lakshmidevi'],
        ['durga', 'kanaka durga', 'kanakadurga', 'ammavaru'],
        ['murugan', 'subrahmanya', 'subramanya', 'kartikeya', 'skanda'],
        ['narasimha', 'narasimhaswamy', 'lakshmi narasimha', 'nrusimha', 'nrisimha'],
        ['rama', 'ram', 'sri rama', 'ramachandra', 'seetharama', 'sitarama'],
        ['krishna', 'krishnaa', 'gopala', 'govinda'],
        ['saraswati', 'saraswathi', 'sarasvati'],
        ['astrology', 'jyotisha', 'jyotish', 'jyothisham', 'horoscope', 'jathakam', 'kundali'],
        ['astrologer', 'jyotishi', 'siddhanti'],
        ['priest', 'pandit', 'purohit', 'purohitulu', 'pujari', 'poojari'],
        ['temple', 'mandir', 'devalayam', 'gudi', 'kovil', 'alayam'],
        ['panchangam', 'panchang', 'panchanga'],
        ['festival', 'festivals', 'panduga', 'utsav'],
        ['griha pravesam', 'gruhapravesam', 'griha pravesh', 'housewarming'],
        ['satyanarayana', 'satyanarayan', 'sathyanarayana', 'satya narayana'],
        ['deepavali', 'diwali', 'deepawali'],
        ['sankranti', 'sankranthi', 'pongal'],
        ['vinayaka chavithi', 'ganesh chaturthi', 'ganesha chaturthi', 'vinayaka chaturthi'],
        ['dussehra', 'dasara', 'vijayadashami', 'dasera'],
        ['shivaratri', 'shivratri', 'sivaratri'],
        ['ugadi', 'yugadi', 'gudi padwa'],
        ['sloka', 'shloka', 'slokam', 'stotra', 'stotram', 'mantra'],
        ['gita', 'geeta', 'bhagavad gita', 'bhagavadgita'],
        ['tirupati', 'tirumala'],
        ['vijayawada', 'bezawada'],
        ['visakhapatnam', 'vizag', 'vaizag'],
        ['bengaluru', 'bangalore'],
        ['hyderabad', 'secunderabad', 'bhagyanagar'],
        ['homam', 'havan', 'homa', 'yagna', 'yagam'],
        ['abhishekam', 'abhishek', 'abhisheka'],
        ['gotra', 'gothram', 'gotram'],
        ['muhurtham', 'muhurtam', 'muhurat', 'muhurta'],
    ];

    /**
     * Lower-cased ASCII-folded form of free text.
     */
    public static function normalize(string $text): string
    {
        $folded = Str::lower(Str::ascii($text)) ?: Str::lower($text);

        return trim((string) preg_replace('/\s+/', ' ', (string) preg_replace('/[^\p{L}\p{N}\s-]+/u', ' ', $folded)));
    }

    /**
     * Phrase and token variants for a query: alias groups, then common transliteration folds.
     *
     * @return list<list<string>> One list of alternatives per query term (terms are ANDed).
     */
    public static function expand(string $query): array
    {
        $normalized = static::normalize($query);

        if ($normalized === '') {
            return [];
        }

        $terms = [];
        $remaining = ' '.$normalized.' ';

        foreach (static::GROUPS as $group) {
            foreach ($group as $alias) {
                if (str_contains($alias, ' ') && str_contains($remaining, ' '.$alias.' ')) {
                    $terms[] = $group;
                    $remaining = str_replace(' '.$alias.' ', ' ', $remaining);
                }
            }
        }

        foreach (array_filter(explode(' ', trim($remaining))) as $token) {
            if (mb_strlen($token) < 2) {
                continue;
            }

            $variants = [$token, ...static::folds($token)];

            foreach (static::GROUPS as $group) {
                if (array_intersect($variants, $group) !== []) {
                    $variants = [...$variants, ...$group];
                }
            }

            $terms[] = array_values(array_unique($variants));
        }

        return $terms;
    }

    /**
     * Spelling folds for South Indian transliteration (th/t, aa/a, ee/i, oo/u, sh/s, w/v, doubles).
     *
     * @return list<string>
     */
    public static function folds(string $token): array
    {
        $folded = strtr($token, ['aa' => 'a', 'ee' => 'i', 'oo' => 'u', 'th' => 't', 'dh' => 'd', 'sh' => 's', 'w' => 'v', 'ph' => 'p', 'bh' => 'b', 'kh' => 'k']);
        $folded = (string) preg_replace('/(.)\1+/', '$1', $folded);

        $variants = [$folded];

        if (str_ends_with($token, 's') && mb_strlen($token) > 4) {
            $variants[] = mb_substr($token, 0, -1);
        }

        return array_values(array_unique(array_filter($variants, fn (string $variant): bool => $variant !== $token && mb_strlen($variant) >= 2)));
    }

    /**
     * Narrow a listing query to rows whose columns match every term of a free-text query
     * (alias groups and transliteration folds included). Non-Latin queries match as typed.
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $builder
     * @param  list<string>  $columns  Qualified column names.
     * @return Builder<TModel>
     */
    public static function constrain(Builder $builder, string $query, array $columns): Builder
    {
        $query = trim($query);

        if ($query === '') {
            return $builder;
        }

        if (preg_match('/[^\x00-\x7F]/', $query)) {
            return $builder->where(function (Builder $group) use ($columns, $query): void {
                foreach ($columns as $column) {
                    $group->orWhere($column, 'like', '%'.$query.'%');
                }
            });
        }

        foreach (static::expand($query) as $variants) {
            $builder->where(function (Builder $group) use ($columns, $variants): void {
                foreach ($columns as $column) {
                    foreach ($variants as $variant) {
                        $group->orWhereRaw('LOWER('.$column.') LIKE ?', ['%'.$variant.'%']);
                    }
                }
            });
        }

        return $builder;
    }
}
