@props([
'products',
'title' => 'Gợi Ý Dành Cho Bạn',
'subtitle' => 'Dựa trên hành vi mua hàng của bạn',
'badge' => 'AI Gợi Ý'
])

@if($products && $products->count() > 0)
<div class="ai-recommendations-section">
    <h3 class="ai-recommendations-title">
        <i class="fas fa-lightbulb"></i>
        {{ $title }}
        <span class="ai-badge">AI</span>
    </h3>
    <p class="ai-recommendations-subtitle">{{ $subtitle }}</p>

    <div class="row">
        @foreach ($products as $product)
        <div class="col-md-3 col-sm-6">
            <div class="products ai-product-card">
                <div class="offer ai-offer">{{ $badge }}</div>
                <div class="thumbnail">
                    <a href="{{ route('user.products_detail', $product->id) }}">
                        <img src="{{ asset("asset/client/images/products/small/{$product->img}") }}" alt="{{ $product->name }}">
                    </a>
                </div>
                <div class="productname" style="height: 42px;">{{ $product->name }}</div>
                <h4 class="price">{{ format_number_to_money($product->price_sell) }} VNĐ</h4>
                <div class="productname" style="padding-bottom: 10px; padding-top: unset;">
                    <x-avg-stars :number="$product->avg_rating ?? 0" />
                    <span style="font-size: 14px;">Đã bán: {{ $product->sum ?? 0 }}</span>
                </div>
                <div class="button_group">
                    <a href="{{ route('user.products_detail', $product->id) }}" class="button add-cart" type="button">Xem Chi Tiết</a>
                </div>
            </div>
        </div>
        @endforeach
    </div>
</div>

<style>
    .ai-recommendations-section {
        margin: 40px 0;
        padding: 30px;
        background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        border-radius: 15px;
        position: relative;
        overflow: hidden;
    }

    .ai-recommendations-section::before {
        content: '';
        position: absolute;
        top: 0;
        left: 0;
        right: 0;
        bottom: 0;
        background: rgba(255, 255, 255, 0.95);
        border-radius: 15px;
        margin: 3px;
    }

    .ai-recommendations-section>* {
        position: relative;
        z-index: 1;
    }

    .ai-recommendations-title {
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 24px;
        color: #333;
        margin-bottom: 5px;
        gap: 10px;
    }

    .ai-recommendations-title i {
        color: #f1c40f;
    }

    .ai-badge {
        background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        color: white;
        font-size: 11px;
        padding: 3px 8px;
        border-radius: 12px;
        font-weight: bold;
        letter-spacing: 1px;
    }

    .ai-recommendations-subtitle {
        text-align: center;
        color: #666;
        font-size: 14px;
        margin-bottom: 25px;
        font-style: italic;
    }

    .ai-product-card {
        transition: transform 0.3s ease, box-shadow 0.3s ease;
        border-radius: 10px;
        overflow: hidden;
        background: white;
        margin-bottom: 20px;
    }

    .ai-product-card:hover {
        transform: translateY(-8px);
        box-shadow: 0 15px 35px rgba(102, 126, 234, 0.2);
    }

    .ai-offer {
        background: linear-gradient(135deg, #667eea 0%, #764ba2 100%) !important;
        color: white !important;
    }

    .ai-recommendations-section .button.add-cart {
        background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        border: none;
        transition: all 0.3s ease;
    }

    .ai-recommendations-section .button.add-cart:hover {
        background: linear-gradient(135deg, #764ba2 0%, #667eea 100%);
        transform: scale(1.05);
    }
</style>
@endif