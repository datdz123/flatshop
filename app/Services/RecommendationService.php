<?php

namespace App\Services;

use App\Models\Order;
use App\Models\OrderDetail;
use App\Models\Product;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class RecommendationService
{
    /**
     * Lấy sản phẩm gợi ý dựa trên hành vi mua hàng (Collaborative Filtering)
     * 
     * Thuật toán:
     * 1. Lấy các sản phẩm user hiện tại đã mua
     * 2. Tìm các user khác có hành vi tương tự (cùng mua những sản phẩm đó)
     * 3. Lấy các sản phẩm mà những user đó đã mua nhưng user hiện tại chưa mua
     * 4. Xếp hạng theo tần suất xuất hiện và rating
     * 5. Nếu user chưa đăng nhập hoặc chưa mua hàng -> gợi ý sản phẩm phổ biến
     *
     * @param int $limit
     * @return \Illuminate\Support\Collection
     */
    public function getRecommendedProducts($limit = 8)
    {
        $userId = Auth::id();

        // Nếu chưa đăng nhập, trả về sản phẩm phổ biến
        if (!$userId) {
            return $this->getPopularProducts($limit);
        }

        // Lấy các product_id mà user đã mua
        $userPurchasedProductIds = $this->getUserPurchasedProductIds($userId);

        // Nếu user chưa mua gì, trả về sản phẩm phổ biến
        if ($userPurchasedProductIds->isEmpty()) {
            return $this->getPopularProducts($limit);
        }

        // Tìm các user khác có hành vi tương tự
        $similarUserIds = $this->findSimilarUsers($userId, $userPurchasedProductIds);

        // Lấy sản phẩm mà các user tương tự đã mua
        $recommendedProductIds = $this->getProductIdsFromSimilarUsers(
            $similarUserIds,
            $userPurchasedProductIds,
            $limit
        );

        // Lấy products từ IDs
        $recommendedProducts = Product::whereIn('id', $recommendedProductIds)
            ->where('status', 1)
            ->whereNull('deleted_at')
            ->get();

        // Nếu không đủ sản phẩm, bổ sung từ cùng danh mục
        if ($recommendedProducts->count() < $limit) {
            $categoryBasedProducts = $this->getCategoryBasedRecommendations(
                $userPurchasedProductIds,
                $recommendedProducts->pluck('id')->toArray(),
                $limit - $recommendedProducts->count()
            );
            $recommendedProducts = $recommendedProducts->merge($categoryBasedProducts);
        }

        // Nếu vẫn không đủ, bổ sung từ sản phẩm phổ biến
        if ($recommendedProducts->count() < $limit) {
            $excludeIds = $userPurchasedProductIds->merge($recommendedProducts->pluck('id'));
            $popularProducts = $this->getPopularProducts(
                $limit - $recommendedProducts->count(),
                $excludeIds->toArray()
            );
            $recommendedProducts = $recommendedProducts->merge($popularProducts);
        }

        return $recommendedProducts;
    }

    /**
     * Lấy các product_id mà user đã mua
     * Cấu trúc: order_details -> products_size -> products_color -> products
     */
    private function getUserPurchasedProductIds($userId)
    {
        return DB::table('order_details')
            ->join('orders', 'order_details.order_id', '=', 'orders.id')
            ->join('products_size', 'order_details.product_size_id', '=', 'products_size.id')
            ->join('products_color', 'products_size.product_color_id', '=', 'products_color.id')
            ->where('orders.user_id', $userId)
            ->where('orders.order_status', Order::STATUS_ORDER['received'])
            ->distinct()
            ->pluck('products_color.product_id');
    }

    /**
     * Tìm các user có hành vi mua hàng tương tự
     */
    private function findSimilarUsers($userId, $userPurchasedProductIds)
    {
        return DB::table('order_details')
            ->join('orders', 'order_details.order_id', '=', 'orders.id')
            ->join('products_size', 'order_details.product_size_id', '=', 'products_size.id')
            ->join('products_color', 'products_size.product_color_id', '=', 'products_color.id')
            ->whereIn('products_color.product_id', $userPurchasedProductIds)
            ->where('orders.user_id', '!=', $userId)
            ->where('orders.order_status', Order::STATUS_ORDER['received'])
            ->distinct()
            ->limit(20)
            ->pluck('orders.user_id');
    }

    /**
     * Lấy product_id từ các user tương tự đã mua
     */
    private function getProductIdsFromSimilarUsers($similarUserIds, $excludeProductIds, $limit)
    {
        if ($similarUserIds->isEmpty()) {
            return collect();
        }

        return DB::table('order_details')
            ->join('orders', 'order_details.order_id', '=', 'orders.id')
            ->join('products_size', 'order_details.product_size_id', '=', 'products_size.id')
            ->join('products_color', 'products_size.product_color_id', '=', 'products_color.id')
            ->join('products', 'products_color.product_id', '=', 'products.id')
            ->whereIn('orders.user_id', $similarUserIds)
            ->where('orders.order_status', Order::STATUS_ORDER['received'])
            ->whereNotIn('products_color.product_id', $excludeProductIds)
            ->where('products.status', 1)
            ->whereNull('products.deleted_at')
            ->distinct()
            ->limit($limit)
            ->pluck('products_color.product_id');
    }

    /**
     * Lấy sản phẩm cùng danh mục với những gì user đã mua
     */
    private function getCategoryBasedRecommendations($userPurchasedProductIds, $excludeIds, $limit)
    {
        $categoryIds = Product::whereIn('id', $userPurchasedProductIds)
            ->pluck('category_id')
            ->unique();

        if ($categoryIds->isEmpty()) {
            return collect();
        }

        return Product::whereIn('category_id', $categoryIds)
            ->whereNotIn('id', array_merge($userPurchasedProductIds->toArray(), $excludeIds))
            ->where('status', 1)
            ->whereNull('deleted_at')
            ->orderBy('created_at', 'desc')
            ->limit($limit)
            ->get();
    }

    /**
     * Lấy sản phẩm phổ biến (fallback khi không có dữ liệu hành vi)
     */
    public function getPopularProducts($limit = 8, $excludeIds = [])
    {
        // Lấy product_id có nhiều lượt mua nhất
        $popularProductIds = DB::table('order_details')
            ->join('products_size', 'order_details.product_size_id', '=', 'products_size.id')
            ->join('products_color', 'products_size.product_color_id', '=', 'products_color.id')
            ->join('products', 'products_color.product_id', '=', 'products.id')
            ->select('products_color.product_id', DB::raw('SUM(order_details.quantity) as total_sold'))
            ->when(!empty($excludeIds), function ($query) use ($excludeIds) {
                return $query->whereNotIn('products_color.product_id', $excludeIds);
            })
            ->where('products.status', 1)
            ->whereNull('products.deleted_at')
            ->groupBy('products_color.product_id')
            ->orderBy('total_sold', 'desc')
            ->limit($limit)
            ->pluck('product_id');

        // Nếu không đủ, bổ sung sản phẩm mới nhất
        if ($popularProductIds->count() < $limit) {
            $additionalProducts = Product::whereNotIn('id', array_merge($excludeIds, $popularProductIds->toArray()))
                ->where('status', 1)
                ->whereNull('deleted_at')
                ->orderBy('created_at', 'desc')
                ->limit($limit - $popularProductIds->count())
                ->pluck('id');

            $popularProductIds = $popularProductIds->merge($additionalProducts);
        }

        return Product::whereIn('id', $popularProductIds)
            ->where('status', 1)
            ->whereNull('deleted_at')
            ->get();
    }

    /**
     * Tìm kiếm sản phẩm để gợi ý (autocomplete)
     */
    public function searchSuggestions($keyword, $limit = 6)
    {
        if (empty($keyword) || strlen($keyword) < 2) {
            return collect();
        }

        return Product::select('id', 'name', 'img', 'price_sell')
            ->where('name', 'LIKE', "%{$keyword}%")
            ->where('status', 1)
            ->whereNull('deleted_at')
            ->orderByRaw("
                CASE 
                    WHEN name LIKE ? THEN 1
                    WHEN name LIKE ? THEN 2
                    ELSE 3
                END
            ", ["{$keyword}%", "% {$keyword}%"])
            ->limit($limit)
            ->get();
    }

    /**
     * Lấy sản phẩm tương tự dựa trên sản phẩm đang xem
     * Thuật toán:
     * 1. Tìm user đã mua sản phẩm này
     * 2. Lấy các sản phẩm khác mà những user đó cũng đã mua
     * 3. Nếu thiếu, bổ sung từ cùng danh mục
     *
     * @param int $productId
     * @param int $limit
     * @return \Illuminate\Support\Collection
     */
    public function getSimilarProducts($productId, $limit = 4)
    {
        $currentProduct = Product::find($productId);
        if (!$currentProduct) {
            return collect();
        }

        // Tìm user đã mua sản phẩm này
        $usersWhoBought = DB::table('order_details')
            ->join('orders', 'order_details.order_id', '=', 'orders.id')
            ->join('products_size', 'order_details.product_size_id', '=', 'products_size.id')
            ->join('products_color', 'products_size.product_color_id', '=', 'products_color.id')
            ->where('products_color.product_id', $productId)
            ->where('orders.order_status', Order::STATUS_ORDER['received'])
            ->distinct()
            ->pluck('orders.user_id');

        $similarProductIds = collect();

        // Nếu có user đã mua, lấy sản phẩm họ cũng mua
        if ($usersWhoBought->isNotEmpty()) {
            $similarProductIds = DB::table('order_details')
                ->join('orders', 'order_details.order_id', '=', 'orders.id')
                ->join('products_size', 'order_details.product_size_id', '=', 'products_size.id')
                ->join('products_color', 'products_size.product_color_id', '=', 'products_color.id')
                ->join('products', 'products_color.product_id', '=', 'products.id')
                ->whereIn('orders.user_id', $usersWhoBought)
                ->where('orders.order_status', Order::STATUS_ORDER['received'])
                ->where('products_color.product_id', '!=', $productId)
                ->where('products.status', 1)
                ->whereNull('products.deleted_at')
                ->distinct()
                ->limit($limit)
                ->pluck('products_color.product_id');
        }

        // Nếu không đủ, bổ sung từ cùng danh mục
        if ($similarProductIds->count() < $limit) {
            $categoryProducts = Product::where('category_id', $currentProduct->category_id)
                ->where('id', '!=', $productId)
                ->whereNotIn('id', $similarProductIds)
                ->where('status', 1)
                ->whereNull('deleted_at')
                ->orderBy('created_at', 'desc')
                ->limit($limit - $similarProductIds->count())
                ->pluck('id');

            $similarProductIds = $similarProductIds->merge($categoryProducts);
        }

        // Nếu vẫn không đủ, lấy sản phẩm phổ biến
        if ($similarProductIds->count() < $limit) {
            $popularProducts = $this->getPopularProducts(
                $limit - $similarProductIds->count(),
                array_merge([$productId], $similarProductIds->toArray())
            );

            return Product::whereIn('id', $similarProductIds)
                ->where('status', 1)
                ->whereNull('deleted_at')
                ->get()
                ->merge($popularProducts);
        }

        return Product::whereIn('id', $similarProductIds)
            ->where('status', 1)
            ->whereNull('deleted_at')
            ->get();
    }
}
