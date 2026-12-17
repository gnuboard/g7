<?php

namespace App\Fields\Types;

use App\Models\FieldDefinition;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;

/**
 * 날짜.
 *
 * 가장 이른 날·가장 늦은 날은 날짜(`2026-01-01`) 또는 상대 기준(`today`, `after_today`)으로 정한다.
 * 상대 기준의 「오늘」은 사이트 시간대의 오늘이다.
 *
 * @since 7.2.0
 */
class DateType extends AbstractFieldType
{
    /** 상대 기준: 오늘까지(오늘 포함) */
    public const RELATIVE_TODAY = 'today';

    /** 상대 기준: 오늘 이후(오늘 제외) */
    public const RELATIVE_AFTER_TODAY = 'after_today';

    /** 입력·저장 형식 */
    protected const FORMAT = 'Y-m-d';

    /** 경계의 방향 — 제한 값 이름이기도 하다 */
    protected const SIDE_MIN = 'min';

    protected const SIDE_MAX = 'max';

    protected array $features = [self::FEATURE_SIGNUP, self::FEATURE_SEARCH, self::FEATURE_LIST_COLUMN];

    /**
     * {@inheritDoc}
     */
    public function key(): string
    {
        return 'date';
    }

    /**
     * {@inheritDoc}
     */
    public function category(): string
    {
        return 'datetime';
    }

    /**
     * {@inheritDoc}
     */
    public function rules(FieldDefinition $definition, string $attribute): array
    {
        return [$attribute => ['string', 'date_format:'.static::FORMAT, ...$this->boundRules($definition)]];
    }

    /**
     * {@inheritDoc}
     */
    public function serialize(FieldDefinition $definition, mixed $value): array
    {
        return [
            'value_date' => $value === null ? null : $this->parse((string) $value),
            'value_index' => $value === null ? null : (string) $value,
        ];
    }

    /**
     * {@inheritDoc}
     */
    public function deserialize(FieldDefinition $definition, array $columns): mixed
    {
        $date = $columns['value_date'] ?? null;

        return $date === null ? null : Carbon::parse($date)->format(static::FORMAT);
    }

    /**
     * {@inheritDoc}
     */
    public function constraintRules(): array
    {
        $bound = ['nullable', 'string', function (string $attribute, mixed $value, \Closure $fail) {
            if (is_string($value) && $value !== '' && ! $this->isValidBound($value)) {
                $fail(__('fields.validation.date_bound_invalid'));
            }
        }];

        return ['constraints.min' => $bound, 'constraints.max' => $bound];
    }

    /**
     * {@inheritDoc}
     */
    public function constraintConflicts(array $constraints, array $options = []): array
    {
        $min = $this->resolveBound($constraints['min'] ?? null, self::SIDE_MIN);
        $max = $this->resolveBound($constraints['max'] ?? null, self::SIDE_MAX);

        return $min !== null && $max !== null && $min > $max
            ? ['max' => __('fields.validation.date_range_reversed')]
            : [];
    }

    /**
     * 화면에 내줄 제한 값을 반환합니다.
     *
     * 상대 기준(`today`, `after_today`)을 사이트 시간대의 실제 경계로 풀어 준다 — 입력칸이 브라우저 시간대의 오늘로 어림하면
     * 서버가 받는 날과 달력에서 고를 수 있는 날이 어긋난다.
     *
     * @param  array<string, mixed>  $constraints  제한 값
     * @return array<string, mixed> 경계를 푼 제한 값
     */
    public function publicConstraints(array $constraints): array
    {
        foreach ([self::SIDE_MIN, self::SIDE_MAX] as $side) {
            $bound = $this->resolveBound($constraints[$side] ?? null, $side);
            if ($bound !== null) {
                $constraints[$side] = str_replace(' ', 'T', $bound);
            }
        }

        return $constraints;
    }

    /**
     * 이미 저장된 값을 그대로 다시 보낸 요청에는 상대 기준을 걸지 않는 규칙을 반환합니다.
     *
     * 「오늘부터」로 받은 날짜는 시간이 지나면 저절로 범위를 벗어난다. 그때마다 거절하면 다른 칸만 고치려는 수정까지 막힌다.
     * 새로 고른 값과 날짜를 직접 정한 경계는 그대로 검사한다.
     *
     * @param  FieldDefinition  $definition  항목 정의
     * @param  string  $attribute  검증 속성 이름
     * @param  mixed  $stored  저장된 값
     * @return array<string, array<int, mixed>> 검증 규칙
     */
    public function rulesForStored(FieldDefinition $definition, string $attribute, mixed $stored): array
    {
        $fixed = clone $definition;
        $fixed->constraints = array_filter(
            $definition->constraints ?? [],
            fn ($value) => ! in_array($value, [self::RELATIVE_TODAY, self::RELATIVE_AFTER_TODAY], true),
        );

        $full = $this->rules($definition, $attribute);
        $relaxed = $this->rules($fixed, $attribute);
        foreach ($full as $path => $rules) {
            $relative = array_values(array_filter(
                array_diff(array_filter($rules, 'is_string'), $relaxed[$path] ?? []),
                fn (string $rule) => str_contains($rule, '_or_equal:'),
            ));
            if ($relative === []) {
                continue;
            }

            $kept = $path === $attribute ? $stored : (is_array($stored) ? ($stored[substr($path, strlen($attribute) + 1)] ?? null) : null);
            $relaxed[$path][] = function (string $attr, mixed $value, \Closure $fail) use ($relative, $kept) {
                if ($value === $kept) {
                    return;
                }
                // 항목 이름은 바깥 검증기가 :attribute 자리에 넣는다.
                $check = Validator::make(['value' => $value], ['value' => $relative], [], ['value' => ':attribute']);
                if ($check->fails()) {
                    $fail($check->errors()->first('value'));
                }
            };
        }

        return $relaxed;
    }

    /**
     * 가장 이른 날·가장 늦은 날 규칙을 만듭니다.
     *
     * @param  FieldDefinition  $definition  항목 정의
     * @return array<int, string> after_or_equal·before_or_equal 규칙
     */
    protected function boundRules(FieldDefinition $definition): array
    {
        $rules = [];
        $min = $this->resolveBound($definition->constraint('min'), self::SIDE_MIN);
        $max = $this->resolveBound($definition->constraint('max'), self::SIDE_MAX);

        if ($min !== null) {
            $rules[] = 'after_or_equal:'.$min;
        }
        if ($max !== null) {
            $rules[] = 'before_or_equal:'.$max;
        }

        return $rules;
    }

    /**
     * 경계 값을 그 값까지 포함하는 실제 날짜로 풉니다.
     *
     * `today` 는 오늘을 포함한다. `after_today` 는 오늘을 뺀다 — 가장 이른 날에 쓰면 「내일부터」, 가장 늦은 날에 쓰면
     * 「어제까지」다(항목 창은 가장 늦은 날의 이 선택지를 「오늘 이전」으로 보인다).
     *
     * @param  mixed  $bound  날짜 문자열 또는 상대 기준
     * @param  string  $side  가장 이른 날(min)인지 가장 늦은 날(max)인지
     * @return string|null 풀린 경계 (없거나 잘못되면 null)
     */
    protected function resolveBound(mixed $bound, string $side): ?string
    {
        if (! is_string($bound) || $bound === '' || ! $this->isValidBound($bound)) {
            return null;
        }

        if (in_array($bound, [self::RELATIVE_TODAY, self::RELATIVE_AFTER_TODAY], true)) {
            $day = Carbon::now(config('app.default_user_timezone', config('app.timezone')));
            if ($bound === self::RELATIVE_AFTER_TODAY) {
                $day = $side === self::SIDE_MIN ? $day->addDay() : $day->subDay();
            }
            $bound = $day->format('Y-m-d');
        }

        return $this->boundary($bound, $side);
    }

    /**
     * 날짜 경계를 이 유형의 값과 견줄 모양으로 바꿉니다.
     *
     * @param  string  $bound  날짜 문자열
     * @param  string  $side  가장 이른 날(min)인지 가장 늦은 날(max)인지
     * @return string 견줄 경계
     */
    protected function boundary(string $bound, string $side): string
    {
        return $bound;
    }

    /**
     * 경계 값 형식이 맞는지 반환합니다.
     *
     * @param  string  $bound  날짜 문자열 또는 상대 기준
     * @return bool 맞으면 true
     */
    protected function isValidBound(string $bound): bool
    {
        if (in_array($bound, [self::RELATIVE_TODAY, self::RELATIVE_AFTER_TODAY], true)) {
            return true;
        }

        return $this->parse($bound) !== null;
    }

    /**
     * 입력 형식 문자열을 시각으로 바꿉니다.
     *
     * @param  string  $value  입력 형식 문자열
     * @return Carbon|null 시각 (형식이 다르면 null)
     */
    protected function parse(string $value): ?Carbon
    {
        try {
            $parsed = Carbon::createFromFormat('!'.static::FORMAT, $value);
        } catch (\Throwable) {
            return null;
        }

        return $parsed !== false && $parsed->format(static::FORMAT) === $value ? $parsed : null;
    }
}
