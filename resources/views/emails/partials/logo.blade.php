{{-- The shop's logo, or its name when it has none ($brand: AppServiceProvider view composer) --}}
@if (! empty($brand['logo']))
    <img src="{{ $brand['logo'] }}" alt="{{ $brand['name'] }}" class="logo">
@else
    <div style="font-size: 22px; font-weight: bold; letter-spacing: 1px; color: #111; margin-bottom: 15px;">{{ $brand['name'] }}</div>
@endif
