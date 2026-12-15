<div class="ai-result-grid ai-result-grid--classic">
    @foreach($products as $product)
        <article class="product-card ai-result-card" data-product-id="{{ $product['id'] }}">
            <div class="product-thumb">
                <a href="{{ $product['url'] }}">
                    <img src="{{ $product['image'] }}" alt="{{ $product['name'] }}" width="400" height="400" loading="lazy" decoding="async">
                </a>
            </div>
            <div class="product-content">
                <h3 class="product-title"><a href="{{ $product['url'] }}">{{ $product['name'] }}</a></h3>
                <div class="product-price">
                    <span class="new-price">Tk {{ number_format($product['price']) }}</span>
                    @if($product['old_price'] > $product['price'])
                        <del class="old-price">Tk {{ number_format($product['old_price']) }}</del>
                    @endif
                </div>
                @if(!empty($product['variants']))
                    <ul class="ai-variant-facts">
                        @foreach(array_slice($product['variants'], 0, 2) as $variant)
                            <li>{{ $variant }}</li>
                        @endforeach
                    </ul>
                @endif
                <div class="ai-reason-chips">
                    @foreach($product['chips'] as $chip)
                        <span class="ai-reason-chip">{{ $chip }}</span>
                    @endforeach
                </div>
            </div>
        </article>
    @endforeach
</div>
