<?php

declare(strict_types=1);

namespace App\Portal\Form;

use App\Shared\Validator\CleanText;
use App\Venues\ValueObject\Package;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * The shape of a package request on the price page (the form layer of the validation strategy). The message
 * keys are in the `validators` domain.
 *
 * `location` and `phone` stop at the width of `crm_companies.name` and `crm_companies.phone`: an unknown
 * sender becomes a company named after the location, and nothing in Crm cuts a value down.
 *
 * Strict e-mail mode because the default `html5` mode accepts `a..b@x.ch`, which `Address` refuses when the
 * staff mail takes it as reply-to. `CleanText` runs before `Email`, which hands the value to its message: the
 * ICU formatter throws on invalid UTF-8 in a parameter.
 *
 * `name` and `location` are one line, as the names of `InquiryData` are: both reach the mail's subject and the
 * CRM's company name. `CleanText` runs first there too, for the same reason as before `Email`.
 *
 * `package` is a paid `Package`: the free one needs no request. The form offers only requestable() and the
 * `Choice` refuses the rest, so the data class holds the rule even without the form.
 */
final class PackageRequestData
{
    private const CONTROL_CHARACTER = '/[\x00-\x1F\x7F]/';

    #[Assert\NotBlank(message: 'package_request.name.required')]
    #[Assert\Length(max: 120, maxMessage: 'package_request.name.too_long')]
    #[Assert\Sequentially(constraints: [
        new CleanText(),
        new Assert\Regex(pattern: self::CONTROL_CHARACTER, message: 'package_request.name.invalid', match: false),
    ])]
    public ?string $name = null;

    #[Assert\NotBlank(message: 'package_request.location.required')]
    #[Assert\Length(max: 150, maxMessage: 'package_request.location.too_long')]
    #[Assert\Sequentially(constraints: [
        new CleanText(),
        new Assert\Regex(pattern: self::CONTROL_CHARACTER, message: 'package_request.location.invalid', match: false),
    ])]
    public ?string $location = null;

    #[Assert\NotBlank(message: 'package_request.email.required')]
    #[Assert\Sequentially(constraints: [
        new CleanText(),
        new Assert\Email(message: 'package_request.email.invalid', mode: Assert\Email::VALIDATION_MODE_STRICT),
    ])]
    #[Assert\Length(max: 254, maxMessage: 'package_request.email.too_long')]
    public ?string $email = null;

    #[Assert\Length(max: 40, maxMessage: 'package_request.phone.too_long')]
    #[CleanText]
    public ?string $phone = null;

    #[Assert\NotBlank(message: 'package_request.package.required')]
    #[Assert\Choice(callback: [self::class, 'requestable'], message: 'package_request.package.required')]
    public ?Package $package = null;

    #[Assert\Length(max: 2000, maxMessage: 'package_request.message.too_long')]
    #[CleanText]
    public ?string $message = null;

    /**
     * The packages a location can ask for, cheapest first.
     *
     * @return list<Package>
     */
    public static function requestable(): array
    {
        return array_values(array_filter(Package::cases(), static fn (Package $package): bool => $package->isPaid()));
    }
}
