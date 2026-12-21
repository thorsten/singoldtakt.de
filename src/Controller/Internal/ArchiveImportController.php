<?php

declare(strict_types=1);

namespace App\Controller\Internal;

use App\Archive\ArchiveImporter;
use JsonException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Receives one month of the archive from the GitHub Actions workflow import-archive.yml (bearer IMPORT_TOKEN).
 */
final readonly class ArchiveImportController
{
    public function __construct(
        private ArchiveImporter $importer,
    ) {}

    #[Route('/api/internal/import/archive', name: 'internal_import_archive', methods: ['POST'])]
    public function __invoke(Request $request): JsonResponse
    {
        try {
            $payload = json_decode($request->getContent(), true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            $payload = null;
        }
        if (!is_array($payload)) {
            return new JsonResponse(['status' => 'failed', 'message' => 'Body must be a JSON object.'], 400);
        }

        $result = $this->importer->import($payload);

        return new JsonResponse($result->toArray(), $result->isSuccess() ? 200 : 422);
    }
}
