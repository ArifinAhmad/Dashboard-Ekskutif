<section class="ikm-dashboard-section quality-survey-dashboard-section {{ $sectionClass }}">
    <div class="service-section-head"><div><span class="eyebrow">{{ $eyebrow }}</span><h2>{{ $title }} {{ $year }}</h2><p>{{ $description }}</p></div>@if(auth()->user()->hasPermission('quality-indicator.manage'))<a class="button secondary" href="{{ $manageUrl }}">Kelola {{ $acronym }}</a>@endif</div>
    @if($surveys->isEmpty())
        <div class="panel imn-empty">Data {{ $name }} untuk tahun {{ $year }} belum tersedia.</div>
    @else
        <div class="ikm-dashboard-grid">
        @foreach($surveys as $survey)
            <article class="ikm-dashboard-card">
                <div class="ikm-dashboard-head"><span>{{ $survey->period_label }}</span><b>{{ number_format($survey->respondents, 0, ',', '.') }} responden</b></div>
                <div class="ikm-dashboard-score"><strong>{{ number_format((float) $survey->achievement_100, 2, ',', '.') }}</strong><span>/ 100</span></div>
                <div class="ikm-dashboard-scale"><small>Skala 4</small><strong>{{ number_format($survey->achievement_4, 2, ',', '.') }}</strong></div>
                <div class="ikm-dashboard-progress"><span style="width:{{ min(100, (float) $survey->achievement_100) }}%"></span></div>
            </article>
        @endforeach
        </div>
    @endif
</section>
