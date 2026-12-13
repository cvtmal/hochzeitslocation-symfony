<?php

declare(strict_types=1);

namespace App\Cms\Controller;

use App\Cms\ReadModel\RegionTown;
use App\Cms\ReadModel\RegionTownQuery;
use App\Geo\ValueObject\Canton;
use App\Shared\Translation\LocalizedRoutes;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The town combobox of the region editor (#76), in `ComboboxType`'s select mode: the value is
 * the town id, which the editor turns into a BFS number or a circle centre.
 */
#[IsGranted('ROLE_EDITOR')]
#[IsCsrfTokenValid('admin_api', tokenKey: 'X-CSRF-Token', methods: ['POST', 'PUT', 'PATCH', 'DELETE'], tokenSource: IsCsrfTokenValid::SOURCE_HEADER)]
final class RegionTownLookupController extends AbstractController
{
    public function __construct(
        private readonly RegionTownQuery $towns,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('/admin/api/cms/regionen/orte', name: 'admin_api_cms_region_towns', methods: ['GET'], options: [LocalizedRoutes::UNLOCALIZED => true])]
    public function __invoke(Request $request): JsonResponse
    {
        return new JsonResponse(['options' => array_map(
            fn (RegionTown $town): array => [
                'value' => $town->id,
                'label' => $town->label(),
                'detail' => Canton::from($town->cantonCode)->trans($this->translator),
            ],
            $this->towns->search($this->query($request)),
        )]);
    }

    /**
     * It reads `all()` because `get()` would answer an array `q` with a 400; invalid UTF-8 or a
     * NUL would fail in Postgres, so they search nothing (TownOptions::query()).
     */
    private function query(Request $request): string
    {
        $q = $request->query->all()['q'] ?? null;

        return \is_string($q) && mb_check_encoding($q, 'UTF-8') && !str_contains($q, "\0") ? $q : '';
    }
}
