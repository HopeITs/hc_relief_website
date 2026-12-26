{{-- Folded card, outside: the upper half is upside down so it reads upright once folded; the lower half is the cover. --}}
@php
    $phone = (string) config('f2f.card_phone');
    [$dial, $number] = [mb_substr($phone, 0, -7), mb_substr($phone, -7)];
@endphp
<article class="card cp" lang="ar"><div class="frame">
    <div class="half turned">
        <div class="verse">"فَرِحِينَ فِي الرَّجَاءِ، صَابِرِينَ فِي الضِّيْقِ، مُواظِبِينَ عَلَى الصَّلاَةِ"</div>
        <small>(رومية <span class="ltr">12:12</span>)</small>
        <div class="rules">
            <div>يُرجى إحضار هذا الكرت عند الاستلام</div>
            <div>يُرجى التقيّد بالموعد المحدد لتوزيع المساعدة</div>
            <div>يُرجى إحضار دفتر العائلة والهوية الشخصية عند الاستلام</div>
            @if($note !== '')<div class="extra">{{ $note }}</div>@endif
        </div>
        <div class="contact">في حال وجود أيّ شكوى أو استفسار يرجى التواصل معنا على الأرقام</div>
        <div class="phones">
            <span><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M12 3a9 9 0 0 0-7.7 13.6L3 21l4.5-1.2A9 9 0 1 0 12 3z"/><path d="M8.5 7.5c-1 1.2-.5 3.5 1.7 5.7s4.5 2.7 5.7 1.7l-2-1.9-1.3.6c-.9-.5-1.6-1.2-2.1-2.1l.6-1.3z" fill="currentColor" stroke="none"/></svg><span>{{ $dial }}<b>{{ $number }}</b></span></span>
            <span><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><rect x="6" y="2" width="12" height="20" rx="1.5"/><path d="M6 5h12M6 18.5h12"/></svg><span>{{ $dial }}<b>{{ $number }}</b></span></span>
        </div>
        <div class="band"></div>
    </div>
    <div class="half">
        <div class="logos">
            @if($c->partner_logo)<img src="{{ $c->partner_logo }}" alt="{{ $c->partner }}">@else<strong>{{ $c->partner }}</strong>@endif
            @if($c->design === 'cp')
                <img class="f2f" src="/assets/cards/family-to-family.png" alt="Family to Family">
                <img class="caritas" src="/assets/cards/caritas-poland.png" alt="Caritas Poland">
            @else
                <strong>{{ $c->program }}</strong>
                @if($c->program_logo)<img src="{{ $c->program_logo }}" alt="">@endif
            @endif
        </div>
        <div class="who">
            <div>
                <div class="line">رمز العائلة: <b><span class="ltr">{{ $c->code }}</span></b></div>
                <div class="line">اسم المستفيد: <b @class(['long' => mb_strlen($c->receiver) > 20])>{{ $c->receiver }}&nbsp;</b></div>
                <div class="line">اسم المستفيد الثاني: <b @class(['long' => mb_strlen($c->second) > 15])>{{ $c->second }}&nbsp;</b></div>
                {{-- Left for the pen until it is known which number is meant (task board, K1). --}}
                <div class="line">الرقم: <b>&nbsp;</b></div>
            </div>
            {!! $c->svg !!}
        </div>
    </div>
</div></article>
