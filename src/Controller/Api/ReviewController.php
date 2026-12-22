<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Stats\YearReview;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\Cache;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Review of a calendar year: pending until the year is over and its December is archived, 404 for unknown years.
 */
#[Cache(maxage: 3600, public: true)]
final readonly class ReviewController
{
    public function __construct(
        private YearReview $review,
    ) {}

    #[Route('/api/review/{year}', name: 'api_review', requirements: ['year' => '\d{4}'], methods: ['GET'])]
    public function __invoke(int $year): JsonResponse
    {
        $review = $this->review->of($year);
        if (null === $review) {
            return new JsonResponse(['message' => 'Unknown year.'], 404);
        }

        return new JsonResponse($review);
    }
}
