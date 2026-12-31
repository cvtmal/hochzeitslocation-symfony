<?php

declare(strict_types=1);

namespace App\Portal\Controller;

use App\Cms\ValueObject\VenueNumber;
use App\Portal\Security\PortalVenueVoter;
use App\Shared\Translation\LocalizedRoutes;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * The addresses under which managers entered a location before `/eintragen` (#104): `/neu`, `/einrichten` and one per
 * step. They stand in mails and bookmarks. Every step leads to the entry's bare address, which knows where to go on.
 */
final class OldEntryUrlController extends AbstractController
{
    #[IsGranted('ROLE_PORTAL_USER')]
    #[Route('/konto/locations/neu', name: 'portal_entry_old_start', methods: ['GET'], options: [LocalizedRoutes::UNLOCALIZED => true])]
    public function start(): RedirectResponse
    {
        return $this->redirectToRoute('portal_entry_start');
    }

    #[IsGranted(PortalVenueVoter::EDIT, subject: 'number')]
    #[Route('/konto/locations/{number}/einrichten/{step}', name: 'portal_entry_old', requirements: ['number' => VenueNumber::REQUIREMENT, 'step' => 'texte|ausstattung|hochzeit|fotos|kontakt|pruefen'], defaults: ['step' => null], methods: ['GET'], options: [LocalizedRoutes::UNLOCALIZED => true])]
    public function resume(int $number): RedirectResponse
    {
        return $this->redirectToRoute('portal_entry', ['number' => $number]);
    }
}
