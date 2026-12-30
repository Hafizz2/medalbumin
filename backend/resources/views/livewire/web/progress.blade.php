@php $t = $overview['totals']; @endphp
<div class="flex flex-col gap-5">
    <h1 class="font-display text-3xl font-semibold">Progress</h1>
    <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
        @foreach ([[number_format($t['answered']), 'answered'], [$t['accuracy'].'%', 'accuracy'], [round($t['study_seconds'] / 3600, 1).' h', 'studied'], [$t['streak'].' days', 'streak']] as [$v, $l])
            <div class="card p-4"><span class="block font-display text-2xl font-bold">{{ $v }}</span><span class="text-xs text-muted">{{ $l }}</span></div>
        @endforeach
    </div>
    <section class="card overflow-hidden">
        <h2 class="h-section px-5 pt-4 pb-3">By subject</h2>
        @forelse ($subjects as $s)
            <div class="flex items-center gap-3 px-5 min-h-[56px] border-t border-divider">
                <span class="w-9 h-9 rounded-xl flex items-center justify-center" style="background: {{ $s['color_bg'] }}; color: {{ $s['color_ink'] }}"><x-icon :name="$s['icon']"/></span>
                <span class="flex-1 text-sm font-medium">{{ $s['name'] }}</span>
                <span class="text-xs text-muted">{{ $s['answered'] }} answered</span>
                <span class="w-12 text-right font-semibold">{{ $s['accuracy'] }}%</span>
            </div>
        @empty
            <p class="px-5 pb-5 text-sm text-muted">Answer a few questions to see your scores here.</p>
        @endforelse
    </section>
</div>
