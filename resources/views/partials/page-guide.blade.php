{{-- "Cara pakai": a header button that opens a few short numbered steps for this page. Pass $steps (list of strings or ['title' => …, 'text' => …, 'note' => …]) and optionally $title. --}}
<details class="page-guide no-print" data-page-guide>
    <summary class="button"><x-icon name="info" />Cara pakai<x-icon name="chevron" class="page-guide-chevron" /></summary>
    <div class="page-guide-card">
        <p class="page-guide-title">{{ $title ?? 'Cara pakai halaman ini' }}</p>
        <ol>
            @foreach($steps as $step)
            <li><span>@if(is_array($step) && !empty($step['title']))<strong>{{ $step['title'] }}.</strong> @endif{{ is_array($step) ? $step['text'] : $step }}@if(is_array($step) && !empty($step['note']))<small>{{ $step['note'] }}</small>@endif</span></li>
            @endforeach
        </ol>
        @isset($footnote)<p class="page-guide-note">{{ $footnote }}</p>@endisset
    </div>
</details>
