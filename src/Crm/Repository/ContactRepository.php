<?php

declare(strict_types=1);

namespace App\Crm\Repository;

use App\Crm\Entity\Contact;
use App\Crm\Exception\ContactNotFound;
use App\Crm\Exception\ContactOfAnotherCompany;
use App\Crm\Exception\NoEmailAddress;
use App\Crm\ValueObject\ContactEmail;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<Contact>
 */
class ContactRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Contact::class);
    }

    /**
     * Loads the contact under `SELECT … FOR UPDATE` (inside the bus transaction).
     *
     * @throws ContactNotFound
     */
    public function lock(string $id): Contact
    {
        $entity = Uuid::isValid($id) ? $this->find($id, LockMode::PESSIMISTIC_WRITE) : null;

        return $entity ?? throw ContactNotFound::forId($id);
    }

    /**
     * The recipient of a templated mail of a deal (an offer, a renewal notice), locked: a contact of the deal's Location
     * with an address.
     *
     * @return array{Contact, string} the contact and its address
     *
     * @throws ContactNotFound
     * @throws ContactOfAnotherCompany
     * @throws NoEmailAddress
     */
    public function lockRecipient(string $contactId, string $companyId): array
    {
        $contact = $this->lock($contactId);
        if ($contact->company()->id() !== $companyId) {
            throw ContactOfAnotherCompany::forContact($contactId);
        }

        return [$contact, $contact->email() ?? throw NoEmailAddress::forContact($contactId)];
    }

    /**
     * Whether another contact of this Location has the address (compared canonically). The same
     * address on another Location is fine (#55). The unique key still decides under concurrency.
     */
    public function emailTaken(string $companyId, string $email, ?string $exceptId = null): bool
    {
        $email = ContactEmail::normalise($email);
        if (null === $email) {
            return false;
        }

        $contact = $this->findOneBy(['company' => $companyId, 'email' => $email]);

        return null !== $contact && $contact->id() !== $exceptId;
    }
}
