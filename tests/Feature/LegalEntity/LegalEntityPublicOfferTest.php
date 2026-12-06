<?php

declare(strict_types=1);

namespace Tests\Feature\LegalEntity;

use App\Livewire\LegalEntity\CreateLegalEntity;
use App\Livewire\LegalEntity\Forms\LegalEntitiesForms;
use App\Repositories\AddressRepository;
use App\Repositories\PhoneRepository;
use App\Models\LegalEntity;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class LegalEntityPublicOfferTest extends TestCase
{
    #[DataProvider('unacceptedOffers')]
    public function test_submission_rejects_unaccepted_offer(array $offer): void
    {
        Http::fake();
        $component = new CreateLegalEntity();
        $component->legalEntityForm = new LegalEntitiesForms($component, 'legalEntityForm');
        $component->boot(app(AddressRepository::class), app(PhoneRepository::class));
        $component->legalEntityForm->knedp = 'test';
        $component->legalEntityForm->publicOffer = $offer;

        try {
            $component->createLegalEntity('test-key', 'test-password');
            $this->fail('Submission must require affirmative consent.');
        } catch (ValidationException $exception) {
            $this->assertSame(['legalEntityForm.publicOffer.consent'], array_keys($exception->errors()));
        }

        Http::assertNothingSent();
    }

    public function test_submission_discards_changes_not_saved_by_next_button(): void
    {
        Http::fake();
        $component = new CreateLegalEntity();
        $component->legalEntityForm = new LegalEntitiesForms($component, 'legalEntityForm');
        $component->boot(app(AddressRepository::class), app(PhoneRepository::class));

        $cacheKey = (new \ReflectionProperty($component, 'entityCacheKey'))->getValue($component);
        Cache::put($cacheKey, new LegalEntity(['edrpou' => '12345678', 'email' => 'saved@example.com']));

        $component->legalEntityForm->edrpou = '87654321';
        $component->legalEntityForm->email = 'unsaved@example.com';
        $component->legalEntityForm->publicOffer = ['consent' => false];

        try {
            $component->createLegalEntity('test-key', 'test-password');
        } catch (ValidationException) {
        }

        $this->assertSame('12345678', $component->legalEntityForm->edrpou);
        $this->assertSame('saved@example.com', $component->legalEntityForm->email);

        Cache::forget($cacheKey);
    }

    public static function unacceptedOffers(): array
    {
        return ['unchecked' => [['consent' => false]], 'missing' => [[]]];
    }
}
