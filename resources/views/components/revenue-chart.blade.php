{{--
    Paid revenue chart card (shadcn "ChartAreaInteractive" pattern) with a 7 days / 30 days / this year toggle.
    $daily: list of {date: Y-m-d, amount} for the last 30 days; $monthly: list of {label: Jan, amount} for this year.
--}}
@props([
    'daily',
    'monthly',
    'year',
    'title' => 'Revenue',
    'headingId' => 'revenue-chart-heading',
    'defaultRange' => '30d',
])

@php
    $peso = static fn (float $amount): string => '₱'.number_format($amount, abs($amount - round($amount)) < 0.005 ? 0 : 2);
    $niceMax = static function (float $peak): float {
        if ($peak <= 0) {
            return 1000.0;
        }
        $magnitude = 10 ** floor(log10($peak));
        foreach ([1, 2, 2.5, 5, 10] as $step) {
            if ($peak <= $step * $magnitude) {
                return $step * $magnitude;
            }
        }

        return 10 * $magnitude;
    };

    $days = collect($daily)->map(static fn (array $point): array => [
        'date' => \Illuminate\Support\Carbon::parse($point['date']),
        'amount' => (float) $point['amount'],
    ])->values();
    $lastSeven = $days->slice(-7)->values();
    $dayCount = $days->count();

    $ranges = [
        '7d' => [
            'button' => '7 days',
            'period' => 'in the last 7 days',
            'points' => $lastSeven->map(static fn (array $p): array => [
                'label' => $p['date']->format('D, M j'),
                'tick' => $p['date']->format('D'),
                'short' => mb_substr($p['date']->format('D'), 0, 1),
                'amount' => $p['amount'],
            ])->all(),
        ],
        '30d' => [
            'button' => '30 days',
            'period' => 'in the last 30 days',
            'points' => $days->map(static fn (array $p, int $i): array => [
                'label' => $p['date']->format('D, M j'),
                'tick' => ($dayCount - 1 - $i) % 7 === 0 ? $p['date']->format('M j') : '',
                'short' => ($dayCount - 1 - $i) % 7 === 0 ? $p['date']->format('j') : '',
                'amount' => $p['amount'],
            ])->all(),
        ],
        'year' => [
            'button' => 'This year',
            'period' => 'in '.$year,
            'points' => collect($monthly)->map(static fn (array $m): array => [
                'label' => $m['label'].' '.$year,
                'tick' => $m['label'],
                'short' => mb_substr($m['label'], 0, 1),
                'amount' => (float) $m['amount'],
            ])->all(),
        ],
    ];

    foreach ($ranges as $key => $range) {
        $amounts = array_column($range['points'], 'amount');
        $total = array_sum($amounts);
        $axisMax = $niceMax($amounts === [] ? 0 : max($amounts));
        $ranges[$key]['total'] = $total;
        $ranges[$key]['summary'] = $peso($total).' collected '.$range['period'];
        $ranges[$key]['axis'] = [
            \App\Services\ReportAnalyticsService::compactPeso($axisMax),
            \App\Services\ReportAnalyticsService::compactPeso($axisMax / 2),
            '₱0',
        ];
        foreach ($range['points'] as $i => $point) {
            $share = $point['amount'] / $axisMax * 100;
            $ranges[$key]['points'][$i]['height'] = $point['amount'] > 0 ? max(1.5, round($share, 2)) : 0;
            $ranges[$key]['points'][$i]['value'] = $peso($point['amount']);
        }
    }

    $defaultRange = array_key_exists($defaultRange, $ranges) ? $defaultRange : '30d';
    $clientRanges = array_map(static fn (array $range): array => [
        'summary' => $range['summary'],
        'points' => array_map(static fn (array $p): array => ['label' => $p['label'], 'value' => $p['value']], $range['points']),
    ], $ranges);
@endphp

<section {{ $attributes->class(['panel chart-card']) }}
         aria-labelledby="{{ $headingId }}"
         x-data="{
             range: @js($defaultRange),
             active: null,
             ranges: @js($clientRanges),
             readout() {
                 const range = this.ranges[this.range];
                 const point = this.active === null ? null : range.points[this.active];
                 return point ? point.label + ' · ' + point.value : range.summary;
             },
         }">
    <header class="chart-card-head">
        <div class="min-w-0">
            <h2 class="hd h2 m-0" id="{{ $headingId }}">{{ $title }}</h2>
            <p class="chart-card-readout" x-text="readout()">{{ $ranges[$defaultRange]['summary'] }}</p>
        </div>
        <div class="seg-group" role="group" aria-label="Revenue period">
            @foreach($ranges as $key => $range)
                <button type="button"
                        class="seg-item"
                        aria-pressed="{{ $key === $defaultRange ? 'true' : 'false' }}"
                        :aria-pressed="String(range === @js($key))"
                        @click="range = @js($key); active = null">{{ $range['button'] }}</button>
            @endforeach
        </div>
    </header>

    @foreach($ranges as $key => $range)
        <figure class="chart-figure" x-show="range === @js($key)" @if($key !== $defaultRange) x-cloak @endif>
            <figcaption class="visually-hidden">Paid invoice totals {{ $range['period'] }}, in Philippine pesos.</figcaption>
            <div class="chart-plot" style="--points: {{ max(1, count($range['points'])) }}" aria-hidden="true">
                <div class="chart-axis">
                    @foreach($range['axis'] as $tick)
                        <span>{{ $tick }}</span>
                    @endforeach
                </div>
                <div class="chart-bars" @mouseleave="active = null">
                    <div class="chart-grid"><span></span><span></span><span></span></div>
                    @foreach($range['points'] as $i => $point)
                        <div class="chart-col"
                             :class="active === {{ $i }} && 'is-active'"
                             @mouseenter="active = {{ $i }}"
                             @click="active = active === {{ $i }} ? null : {{ $i }}">
                            @if($point['height'] > 0)
                                <span class="chart-bar" style="height: {{ $point['height'] }}%"></span>
                            @endif
                        </div>
                    @endforeach
                    @if($range['total'] <= 0)
                        <p class="chart-empty">No payments {{ $range['period'] }}</p>
                    @endif
                </div>
                <span></span>
                <div class="chart-ticks">
                    @foreach($range['points'] as $point)
                        <span><span class="tick-long">{{ $point['tick'] }}</span><span class="tick-short">{{ $point['short'] }}</span></span>
                    @endforeach
                </div>
            </div>
            <table class="visually-hidden">
                <caption>Paid revenue {{ $range['period'] }}</caption>
                <thead>
                    <tr>
                        <th scope="col">Period</th>
                        <th scope="col">Paid revenue</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($range['points'] as $point)
                        <tr>
                            <th scope="row">{{ $point['label'] }}</th>
                            <td>{{ $point['value'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </figure>
    @endforeach
</section>
