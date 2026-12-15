<div class="ai-result-grid ai-result-grid--fm">
    @foreach($products as $product)
        <article class="fm-card fm-product ai-result-card bg-white rounded-2xl p-4 border border-gray-200/80 flex flex-col" data-product-id="{{ $product['id'] }}">
            <div class="fm-product__media relative w-full aspect-square rounded-xl bg-gray-50 overflow-hidden mb-3">
                <a href="{{ $product['url'] }}" class="fm-product__link block w-full h-full" aria-label="{{ $product['name'] }}">
                    <img src="{{ $product['image'] }}" alt="{{ $product['name'] }}" class="w-full h-full object-cover" loading="lazy" decoding="async" width="1000" height="1000">
                </a>
            </div>
            <div class="fm-card__body fm-product__body flex flex-col flex-grow">
                <h3 class="fm-product__title text-sm font-bold text-gray-900 line-clamp-1">
                    <a href="{{ $product['url'] }}">{{ $product['name'] }}</a>
                </h3>
                <div class="fm-product__price flex items-center gap-2 mt-1">
                    <span class="text-sm font-bold text-[#1b5e20]">Tk {{ number_format($product['price']) }}</span>
                    @if($product['old_price'] > $product['price'])
                        <del class="text-xs text-gray-400">Tk {{ number_format($product['old_price']) }}</del>
                    @endif
                </div>
                @if(!empty($product['variants']))
                    <ul class="ai-variant-facts mt-2">
                        @foreach(array_slice($product['variants'], 0, 2) as $variant)
                            <li>{{ $variant }}</li>
                        @endforeach
                    </ul>
                @endif
                <div class="ai-reason-chips mt-2">
                    @foreach($product['chips'] as $chip)
                        <span class="ai-reason-chip">{{ $chip }}</span>
                    @endforeach
                </div>
            </div>
        </article>
    @endforeach
</div>
