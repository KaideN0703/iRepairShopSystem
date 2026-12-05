@php
    $calendarMonths = [
        ['short' => 'J', 'label' => 'Jan'],
        ['short' => 'F', 'label' => 'Feb'],
        ['short' => 'M', 'label' => 'Mar'],
        ['short' => 'A', 'label' => 'Apr'],
        ['short' => 'M', 'label' => 'May'],
        ['short' => 'J', 'label' => 'Jun'],
        ['short' => 'J', 'label' => 'Jul'],
        ['short' => 'A', 'label' => 'Aug'],
        ['short' => 'S', 'label' => 'Sep'],
        ['short' => 'O', 'label' => 'Oct'],
        ['short' => 'N', 'label' => 'Nov'],
        ['short' => 'D', 'label' => 'Dec'],
    ];

    $amountsByLabel = [];
    foreach ($monthlyRevenue as $entry) {
        $amountsByLabel[$entry['label']] = (float) ($entry['amount'] ?? 0);
    }

    $fullYearSeries = [];
    foreach ($calendarMonths as $idx => $cm) {
        $amt = $amountsByLabel[$cm['label']] ?? 0.0;
        $fullYearSeries[] = [
            'idx' => $idx,
            'short' => $cm['short'],
            'label' => $cm['label'],
            'amount' => $amt,
            'formatted' => '₱'.number_format($amt, abs($amt - round($amt)) < 0.005 ? 0 : 2),
        ];
    }

    $ytdRevenue = array_sum(array_column($fullYearSeries, 'amount'));
    $ytdFormatted = '₱'.number_format($ytdRevenue, abs($ytdRevenue - round($ytdRevenue)) < 0.005 ? 0 : 2);
    $peakRevenue = max(0.0, ...array_column($fullYearSeries, 'amount'));

    if ($peakRevenue > 0) {
        $stepMagnitude = 10 ** floor(log10(max(1.0, $peakRevenue / 4)));
        $axisStep = ceil($peakRevenue / (4 * $stepMagnitude)) * $stepMagnitude;
        $axisMax = 4 * $axisStep;
    } else {
        $axisStep = 20000;
        $axisMax = 80000;
    }

    $formatAxisTick = static function (float $val): string {
        if ($val <= 0) {
            return '0k';
        }
        if ($val >= 1000) {
            $k = $val / 1000;

            return (abs($k - round($k)) < 0.05 ? (int) round($k) : number_format($k, 1)).'k';
        }

        return '₱'.number_format($val, 0);
    };
@endphp

<div class="flex flex-1 flex-col justify-between"
     x-data="{
         activeMonth: null,
         months: @js($fullYearSeries),
         year: @js($revenueYear),
         ytdFormatted: @js($ytdFormatted),
         readout() {
             if (this.activeMonth === null) {
                 return 'YTD ' + this.ytdFormatted;
             }
             const m = this.months[this.activeMonth];
             return m ? (m.label + ' ' + this.year + ' · ' + m.formatted) : ('YTD ' + this.ytdFormatted);
         }
     }">
    <header class="flex flex-wrap items-start justify-between gap-x-3 gap-y-1">
        <div>
            <h2 class="hd h2 m-0" id="admin-revenue-heading">Revenue overview</h2>
            <p class="hint m-0 mt-1 text-sm">Monthly revenue &middot; {{ $revenueYear }}</p>
        </div>
        <span class="hint text-xs font-semibold tabular-nums pt-0.5"
              aria-live="polite"
              x-text="readout()">YTD {{ $ytdFormatted }}</span>
    </header>

    <figure class="admin-revenue-chart m-0 mt-5" @mouseleave="activeMonth = null">
        <figcaption class="visually-hidden">Monthly totals from paid invoices in {{ $revenueYear }}, in Philippine pesos.</figcaption>
        <div class="admin-revenue-plot">
            <div class="admin-revenue-axis" aria-hidden="true">
                @foreach(range(4, 0) as $tick)
                    <span>{{ $formatAxisTick($axisStep * $tick) }}</span>
                @endforeach
            </div>
            <div class="admin-revenue-columns" style="--revenue-months: 12;">
                <div class="admin-revenue-gridlines" aria-hidden="true">
                    @for($line = 0; $line <= 4; $line++)
                        <span></span>
                    @endfor
                </div>
                @foreach($fullYearSeries as $month)
                    @php
                        $sharePct = $axisMax > 0 ? min(100, ($month['amount'] / $axisMax) * 100) : 0;
                    @endphp
                    <button type="button"
                            class="admin-revenue-col-btn"
                            :class="{
                                'is-active': activeMonth === {{ $month['idx'] }},
                                'is-dimmed': activeMonth !== null && activeMonth !== {{ $month['idx'] }}
                            }"
                            aria-label="{{ $month['label'] }} {{ $revenueYear }}: {{ $month['formatted'] }}"
                            title="{{ $month['label'] }} {{ $revenueYear }}: {{ $month['formatted'] }}"
                            @mouseenter="activeMonth = {{ $month['idx'] }}"
                            @focus="activeMonth = {{ $month['idx'] }}"
                            @blur="if (activeMonth === {{ $month['idx'] }}) activeMonth = null"
                            @click="activeMonth = activeMonth === {{ $month['idx'] }} ? null : {{ $month['idx'] }}">
                        <span class="admin-revenue-track" aria-hidden="true">
                            @if($month['amount'] > 0)
                                <span class="admin-revenue-bar" @style(['--revenue-share: '.max(4, round($sharePct, 2)).'%'])></span>
                            @endif
                        </span>
                        <span class="admin-revenue-month" aria-hidden="true">{{ $month['short'] }}</span>
                    </button>
                @endforeach
            </div>
        </div>

        @if($peakRevenue <= 0)
            <p class="hint m-0 mt-3 text-center text-xs">Paid invoices settled this year will appear by month.</p>
        @endif

        <table class="visually-hidden">
            <caption>Paid revenue by month, {{ $revenueYear }}</caption>
            <thead>
                <tr>
                    <th scope="col">Month</th>
                    <th scope="col">Paid revenue</th>
                </tr>
            </thead>
            <tbody>
                @foreach($fullYearSeries as $month)
                    <tr>
                        <th scope="row">{{ $month['label'] }}</th>
                        <td>₱{{ number_format($month['amount'], 2) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </figure>
</div>
