<?php

namespace App\Support;

use App\Models\Patient;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Builder;

class AwaitingPatientColors
{
    public const LABELS = [
        'new_without_history' => 'New patient — no history',
        'new_with_history_today' => 'New patient — history entered today',
        'returning_without_activity' => 'Returning patient — no history activity today',
        'returning_with_activity' => 'Returning patient — history added or updated today',
    ];

    public const DEFAULTS = [
        'new_without_history' => '#fef9c3',
        'new_with_history_today' => '#fce7f3',
        'returning_without_activity' => '#fce7f3',
        'returning_with_activity' => '#fce7f3',
    ];

    public static function colors(): array
    {
        $saved = Filament::getTenant()?->getAttribute('AwaitingPatientColors') ?? [];
        $colors = self::DEFAULTS;
        foreach ($colors as $key => $default) {
            if (is_string($saved[$key] ?? null) && preg_match('/^#[0-9a-fA-F]{6}$/D', $saved[$key])) {
                $colors[$key] = strtolower($saved[$key]);
            }
        }

        return $colors;
    }

    public static function withHistoryActivity(Builder $query): Builder
    {
        $start = now()->timezone(config('app.timezone'))->startOfDay();
        $end = $start->copy()->addDay();

        return $query->withCount('patientHistories')->withExists([
            'patientHistories as has_prior_history' => fn (Builder $history) => $history->where('CreatedDate', '<', $start),
            'patientHistories as has_history_activity_today' => fn (Builder $history) => $history->where(fn (Builder $dates) => $dates
                ->where(fn (Builder $created) => $created->where('CreatedDate', '>=', $start)->where('CreatedDate', '<', $end))
                ->orWhere(fn (Builder $modified) => $modified->where('ModifiedDate', '>=', $start)->where('ModifiedDate', '<', $end))),
        ]);
    }

    public static function category(?Patient $patient): ?string
    {
        if (! $patient) {
            return null;
        }
        if ((int) $patient->patient_histories_count === 0) {
            return 'new_without_history';
        }
        if (! $patient->has_prior_history) {
            return 'new_with_history_today';
        }

        return $patient->has_history_activity_today ? 'returning_with_activity' : 'returning_without_activity';
    }

    public static function rowClass(?Patient $patient): ?string
    {
        $category = self::category($patient);

        return $category ? 'waiting-'.str_replace('_', '-', $category) : null;
    }

    public static function tableAttributes(): array
    {
        $styles = [];
        foreach (self::colors() as $key => $color) {
            $variable = '--waiting-'.str_replace('_', '-', $key);
            // Preserve the original dark theme colours until a custom colour is chosen.
            $dark = $color === self::DEFAULTS[$key]
                ? ($key === 'new_without_history' ? 'rgb(161 98 7 / 0.35)' : 'rgb(157 23 77 / 0.4)')
                : sprintf('rgb(%d %d %d / 0.4)', hexdec(substr($color, 1, 2)), hexdec(substr($color, 3, 2)), hexdec(substr($color, 5, 2)));
            $styles[] = "{$variable}: {$color}; {$variable}-dark: {$dark}";
        }

        return ['style' => implode('; ', $styles)];
    }
}
