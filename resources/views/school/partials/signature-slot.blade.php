@php
    $__signature = \App\Models\Signature::activeForPosition($position);
@endphp
@if ($__signature && $__signature->imageUrl())
    <img src="{{ $__signature->pdfImagePath() }}" alt="" style="height: 30px; display: block; margin: 0 auto;">
@endif
<span class="line">{{ $__signature?->title ?: ($label ?? 'Authorized Signature') }}</span>
