<article class="card mcc" lang="ar">
    <div class="top"><b>MCC</b><div>Cash Aid Program<small>For families affected by the earthquake</small></div></div>
    <div class="names">
        <div>الاسم: <b @class(['long' => mb_strlen($c->receiver) > 32])>{{ $c->receiver }}</b></div>
        <div>رمز العائلة: <b class="ltr">{{ $c->code }}</b></div>
        <div>الكنيسة: <b @class(['long' => mb_strlen($c->partner) > 26])>{{ $c->partner }}</b></div>
    </div>
    <div class="qr">{!! $c->svg !!}</div>
    <div class="how">
        <div>*إحضار هذه البطاقة دائماً عند الاستلام</div>
        <div>*إحضار الهوية الشخصية للمستفيد</div>
        <div>*في حال فقدان البطاقة، يرجى مراجعة الجهة المسؤولة عن التوزيع</div>
        @if($note !== '')<div>*{{ $note }}</div>@endif
    </div>
    <div class="foot">Implemented in partnership with <b>Christian Hope Center</b></div>
</article>
