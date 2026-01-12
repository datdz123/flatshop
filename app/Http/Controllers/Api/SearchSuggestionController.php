<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\RecommendationService;
use Illuminate\Http\Request;

class SearchSuggestionController extends Controller
{
    private $recommendationService;

    public function __construct(RecommendationService $recommendationService)
    {
        $this->recommendationService = $recommendationService;
    }

    /**
     * API trả về gợi ý sản phẩm khi tìm kiếm
     */
    public function suggestions(Request $request)
    {
        $keyword = $request->input('keyword', '');
        $products = $this->recommendationService->searchSuggestions($keyword);

        return response()->json([
            'success' => true,
            'data' => $products->map(function ($product) {
                return [
                    'id' => $product->id,
                    'name' => $product->name,
                    'image' => asset("asset/client/images/products/small/{$product->img}"),
                    'price' => format_number_to_money($product->price_sell) . ' VNĐ',
                    'url' => route('user.products_detail', $product->id),
                ];
            }),
        ]);
    }
}
