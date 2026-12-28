<!doctype html><html><head><meta charset="utf-8"><style>
@page{margin:60pt}body{font:12pt "DejaVu Sans";color:#214637}
h1{font:28pt "DejaVu Serif";margin:22pt 0}small{letter-spacing:2pt;color:#914721}
div{border-top:1pt solid #bbb;padding:14pt 0;margin-top:20pt}
</style></head><body>
<small>LEGACY LEAVES / TEST MODE</small>
<h1>Test invoice LL-{{ $order->id }}</h1>
<p>Customer · {{ $order->customer }}</p>
<p>Recorded · {{ $order->paid_at }} UTC</p>
<div>Family membership · 30 days</div>
<p>Period ending {{ $order->valid_until }} UTC</p>
<div>Simulated payment · INR {{ number_format($order->amount/100,2) }}</div>
<p>{{ $order->payment_id }}</p>
<p>For testing only. No funds collected. Invalid for tax purposes.</p>
</body></html>
