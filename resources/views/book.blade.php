<!doctype html>
<html><head><meta charset="utf-8">
<style>
@page {margin: 64pt 56pt 72pt}
body {font-family:"{{ $font }}"; color:#242e2b;font-size:11pt;line-height:1.55;overflow-wrap:break-word}
h1,h2,.kicker,.node {color:{{ $accent }}}
h1 {font-size:28pt;line-height:1.15}
h2 {font-size:20pt;line-height:1.2;margin:8pt 0}
.kicker {font-family:"DejaVu Sans";text-transform:uppercase;letter-spacing:1.5pt;font-size:9pt}
.cover {text-align:center;padding:32pt 12pt 0;border-top:6pt solid {{ $accent }}}
.cover img {max-height:280pt;max-width:390pt;margin-top:20pt}
.cover h1 {margin-top:35pt}
.start {page-break-before:always}
.heading {page-break-inside:avoid;page-break-after:avoid}
.chapter {border-bottom:2pt solid {{ $accent }};padding-bottom:14pt;margin-bottom:26pt}
.photo {max-width:465pt;max-height:350pt;margin-top:12pt}
.node {border:1pt solid {{ $accent }};padding:8pt;text-align:center;margin:auto;width:80%;page-break-inside:avoid}
.focus {background:{{ $accent }};color:white;font-size:15pt}
.stem {border-left:1pt solid {{ $accent }};height:15pt;margin-left:50%}
.heritage .cover {border:4pt double #8b4627;background:#fff9ef;padding-bottom:30pt}
.heritage .chapter {text-align:center;border-bottom:3pt double #8b4627}
.midnight .cover {text-align:left;background:#273856;color:white;padding:32pt}
.midnight .cover h1,.midnight .cover .kicker {color:white}
.midnight .chapter {border-left:6pt solid #273856;border-bottom:none;padding:0 0 0 20pt}
.midnight .cover img {max-width:385pt}
</style></head><body class="{{ $book['theme'] }}">
<div class="cover">
<div class="kicker">Legacy Leaves</div>
<h1>{{ $book['title'] }}</h1>
<div>{{ $book['subtitle'] }}</div>
@if($book['cover'])<img src="{{ $photos[$book['cover']] }}">@endif
</div>
@php($chapter=0)
@foreach($book['blocks'] as $i=>$block)
@if($block['type']==='chapter')
<div class="start chapter"><div class="kicker">Chapter {{ ++$chapter }}</div><h1>{{ $block['text'] }}</h1></div>
@continue
@endif
<div class="heading {{ $i===0 || $book['blocks'][$i-1]['type']!=='chapter'?'start':'' }}">
@if($block['type']==='entry')
@php($entry=$entries[$block['id']])
<div class="kicker">{{ $entry->kind }} &nbsp; {{ $entry->occurred }}</div>
<h2>{{ $entry->title }}</h2>
{{ implode(' · ', array_filter([$people->get($entry->person_id)?->name,$people->get($entry->partner_id)?->name,$entry->place])) }}
@else
<div class="kicker">{{ $block['type']==='bio'?'Biography':'Family connections' }}</div>
<h2>{{ $people[$block['id']]->name }}</h2>
@endif
</div>
@if($block['type']==='diagram')
@php($group=$diagrams[$block['id']]??[])
@foreach(['Parents','Family member','Children'] as $role)
@if($role==='Family member')
<div class="node focus">{{ $people[$block['id']]->name }}</div>
@if(isset($group['Spouses']))
<div style="text-align:center;margin:6pt 0">Spouses &nbsp; · &nbsp; {{ implode(' · ',$group['Spouses']) }}</div>
@endif
@elseif(isset($group[$role]))
@if($role!=='Parents')<div class="stem"></div>@endif
@foreach(array_chunk($group[$role],6) as $names)
<div class="node"><div class="kicker">{{ $role }}</div>{{ implode(' · ',$names) }}</div>
@endforeach
@if($role==='Parents')<div class="stem"></div>@endif
@endif
@endforeach
@else
@foreach(explode("\n",$block['type']==='bio'?$block['text']:($entry->body??'')) as $paragraph)
<p>{{ $paragraph }}</p>
@endforeach
@if($block['type']==='entry')
@foreach($entry->files as $file)
@if($file->is_image)<div><img class="photo" src="{{ $photos[$file->id] }}"></div>@endif
@endforeach
@endif
@endif
@endforeach
</body></html>
