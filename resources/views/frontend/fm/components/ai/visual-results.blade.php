<div class="ai-visual-summary ai-visual-summary--fm">
    <strong>Visual search</strong>
    <span>{{ $payload['visual']['quality'] ?? 'close' }} match</span>
    @if(!empty($payload['visual']['best_score']))
        <span>Best {{ (int) round(((float) $payload['visual']['best_score']) * 100) }}%</span>
    @endif
    @if(!empty($payload['visual']['source']))
        <span>Source: {{ $payload['visual']['source'] }}</span>
    @endif
</div>
@include('frontend.fm.components.ai.search-results', ['products' => $products])
