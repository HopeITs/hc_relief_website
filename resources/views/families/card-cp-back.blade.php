{{-- Folded card, inside: the twelve months; the family's own months are tinted, dated when the appointment is known and ticked once received. --}}
@php($names = ['كانون الثاني', 'شباط', 'آذار', 'نيسان', 'أيار', 'حزيران', 'تموز', 'آب', 'أيلول', 'تشرين الأول', 'تشرين الثاني', 'كانون الأول'])
<article class="card cp" lang="ar"><div class="frame">
    @foreach([0, 6] as $from)
    <div class="half">
        <table>
            @if($from === 0)<thead><tr><th>الشهر</th><th>التاريخ</th><th>الساعة</th><th>تم التسليم</th></tr></thead>@endif
            <tbody>
            @for($i = $from; $i < $from + 6; $i++)
                @php($m = $c->months[$i + 1] ?? null)
                <tr @class(['own' => $m !== null])><th scope="row">{{ $names[$i] }}</th><td>@if($m?->date)<span class="ltr">{{ \Illuminate\Support\Carbon::parse($m->date)->format('d/m/Y') }}</span>@endif</td><td>@if($m?->time)<span class="ltr">{{ $m->time }}</span>@endif</td><td class="tick">{{ $m?->received ? '✓' : '' }}</td></tr>
            @endfor
            </tbody>
        </table>
        @if($from === 6)<div class="band">{{ $year }}</div>@endif
    </div>
    @endforeach
</div></article>
