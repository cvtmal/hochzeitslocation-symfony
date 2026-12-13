<?php

declare(strict_types=1);

namespace App\Cms\Controller;

use App\Cms\ReadModel\CuratedVenueLookupQuery;
use App\Shared\Translation\LocalizedRoutes;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The curated list's (#81) "Eintrag hinzufügen" combobox source, in `ComboboxType`'s answer
 * shape `{"options": [{"value", "label", "detail"}]}`: venues by name or number, published or
 * not. Reads only; the CSRF attribute is the `/admin/api/` convention and leaves a GET unchecked.
 */
#[IsGranted('ROLE_EDITOR')]
#[IsCsrfTokenValid('admin_api', tokenKey: 'X-CSRF-Token', methods: ['POST', 'PUT', 'PATCH', 'DELETE'], tokenSource: IsCsrfTokenValid::SOURCE_HEADER)]
final class CuratedVenueLookupController extends AbstractController
{
    private const int LIMIT = 10;
    private const int MIN_LENGTH = 2;

    public function __construct(
        private readonly CuratedVenueLookupQuery $venues,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('/admin/api/cms/curated-venues', name: 'admin_api_cms_curated_venues', methods: ['GET'], options: [LocalizedRoutes::UNLOCALIZED => true])]
    public function __invoke(Request $request): JsonResponse
    {
        $q = $this->query($request);
        $options = [];
        foreach (null === $q ? [] : $this->venues->search($q, self::LIMIT) as $venue) {
            $parts = [$this->translator->trans('curated.lookup.number', ['number' => $venue->number], 'cms')];
            if ($venue->place->isKnown()) {
                $parts[] = $venue->place->trans($this->translator);
            }
            if (!$venue->published) {
                $parts[] = $this->translator->trans('curated.lookup.unpublished', [], 'cms');
            }
            $options[] = ['value' => $venue->id, 'label' => $venue->name, 'detail' => implode(' · ', $parts)];
        }

        return new JsonResponse(['options' => $options]);
    }

    /**
     * The usable query, or null (as the CRM's `LookupController::query()`): `all()`, because
     * `get()` answers an array with a 400; invalid UTF-8 or a NUL would fail in Postgres; one
     * character lists too much to help, except a venue number.
     */
    private function query(Request $request): ?string
    {
        $q = $request->query->all()['q'] ?? null;
        if (!\is_string($q) || !mb_check_encoding($q, 'UTF-8') || str_contains($q, "\0")) {
            return null;
        }
        $q = trim($q);
        if (1 === preg_match('/\A\d+\z/', $q)) {
            return $q;
        }

        return mb_strlen($q) < self::MIN_LENGTH ? null : $q;
    }
}
