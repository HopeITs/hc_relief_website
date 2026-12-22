<?php

namespace Tests\Unit;

use App\Support\Filters\FilterAsk;
use App\Support\Filters\Multi;
use Tests\TestCase;

/** The sentence box: a sentence picks filter choices, and only among the ones offered. */
class FilterAskTest extends TestCase
{
    private function fields(): array
    {
        return [
            'sex' => ['model' => 'filters.sex', 'label' => 'الجنس', 'options' => ['male' => 'ذكر', 'female' => 'أنثى'], 'words' => ['male' => ['ذكور'], 'female' => ['إناث']]],
            'age' => ['model' => 'filters.age', 'label' => 'العمر', 'options' => ['0-5' => '0 – 5', '18-59' => '18 – 59', '60-130' => '60+'], 'ages' => true],
            'year' => ['model' => 'year', 'label' => 'السنة', 'options' => [2024 => '2024', 2025 => '2025']],
        ];
    }

    public function test_a_sentence_becomes_choices_and_the_rest_is_reported(): void
    {
        $result = FilterAsk::parse('الإناث فوق 60 سنة في 2024 و 2025 زحلة', $this->fields());

        $this->assertSame(['female'], $result['set']['filters.sex']);
        $this->assertSame(['60-130'], $result['set']['filters.age']);
        $this->assertSame(['2024', '2025'], $result['set']['year']);
        $this->assertSame(['زحلة'], $result['unknown']);
    }

    public function test_part_of_a_name_picks_every_choice_with_it_inside_a_sentence_only(): void
    {
        $fields = ['denomination' => ['model' => 'filters.denomination', 'label' => 'الطائفة', 'options' => [1 => 'أرمن أرثوذكس', 2 => 'أرمن كاثوليك', 3 => 'سريان كاثوليك']]];

        $sentence = FilterAsk::parse('العيل يلي من الأرمن', $fields);
        $this->assertSame(['1', '2'], $sentence['set']['filters.denomination']);
        $this->assertSame([], $sentence['unknown']);
        $this->assertSame([], FilterAsk::parse('أرمن', $fields)['set']);
    }

    public function test_values_outside_the_offered_ones_are_dropped(): void
    {
        $this->assertSame(['2025'], Multi::clean(['2025', '1999', ['x'], ''], [2025 => '2025']));
        $this->assertSame([3], Multi::ids(['3', '-1', 'abc']));
    }
}
