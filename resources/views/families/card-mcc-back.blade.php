{{-- Nine payments (up to twelve if the family has more); the day is left for the pen while the appointment is not known. --}}
@php($order = ['الأولى', 'الثانية', 'الثالثة', 'الرابعة', 'الخامسة', 'السادسة', 'السابعة', 'الثامنة', 'التاسعة', 'العاشرة', 'الحادية عشرة', 'الثانية عشرة'])
<article class="card mcc rows" lang="ar">
    <div class="title">مواعيد التوزيعات <span class="ltr">{{ $year }}</span></div>
    @for($i = 0; $i < min(12, max(9, count($c->payments))); $i++)
        @php($p = $c->payments[$i] ?? null)
        <div @class(['row', 'own' => $p !== null])><b>الدفعة {{ $order[$i] }}</b><span>@if($p)<span class="ltr">{{ $p->date ? \Illuminate\Support\Carbon::parse($p->date)->format('d / m / Y') : '........ / '.substr($p->distributed_on, 5, 2).' / '.$year }}</span>@endif</span><span>{{ $p?->is_received ? '✓' : '' }}</span></div>
    @endfor
</article>
