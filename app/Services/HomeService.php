<?php

namespace App\Services;

use App\Repository\Eloquent\ProductRepository;
use App\Repository\Eloquent\ProductReviewRepository;

class HomeService
{
    /**
     * @var ProductRepository
     */
    private $productRepository;

    /**
     * @var ProductReviewRepository
     */
    private $productReviewRepository;

    /**
     * @var RecommendationService
     */
    private $recommendationService;

    /**
     * ProductService constructor.
     *
     * @param ProductRepository $productRepository
     * @param ProductReviewRepository $productReviewRepository
     * @param RecommendationService $recommendationService
     */
    public function __construct(
        ProductRepository $productRepository,
        ProductReviewRepository $productReviewRepository,
        RecommendationService $recommendationService
    ) {
        $this->productRepository = $productRepository;
        $this->productReviewRepository = $productReviewRepository;
        $this->recommendationService = $recommendationService;
    }

    /**
     * Display a listing of the users.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        // lấy sản phẩm bán chạy nhất
        $bellingProducts = $this->productRepository->getBestSellingProduct();
        foreach ($bellingProducts as $key => $bellingProduct) {
            $bellingProducts[$key]->avg_rating = $this->productReviewRepository->avgRatingProduct($bellingProduct->id)->avg_rating ?? 0;
        }

        // lấy sản phẩm mới nhất
        $newProducts = $this->productRepository->getNewProducts();
        foreach ($newProducts as $key => $newProduct) {
            $newProducts[$key]->avg_rating = $this->productReviewRepository->avgRatingProduct($newProduct->id)->avg_rating ?? 0;
            $newProducts[$key]->sum = $this->productRepository->getQuantityBuyProduct($newProduct->id);
        }

        // lấy sản phẩm gợi ý AI dựa trên hành vi mua hàng
        $recommendedProducts = $this->recommendationService->getRecommendedProducts(8);
        foreach ($recommendedProducts as $key => $product) {
            $recommendedProducts[$key]->avg_rating = $product->avg_rating ?? $this->productReviewRepository->avgRatingProduct($product->id)->avg_rating ?? 0;
            $recommendedProducts[$key]->sum = $product->total_sold ?? $this->productRepository->getQuantityBuyProduct($product->id);
        }

        // trả dữ liệu cho controller
        return [
            'title' => TextLayoutTitle("payment_method"),
            'bellingProducts' => $bellingProducts,
            'newProducts' => $newProducts,
            'recommendedProducts' => $recommendedProducts,
        ];
    }
}
