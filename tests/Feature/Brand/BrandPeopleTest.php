<?php

namespace Tests\Feature\Brand;

use App\Livewire\Operator\Portfolio\BrandPeople;
use App\Models\Agreement;
use App\Models\Brand;
use App\Models\CustomerContact;
use App\Models\User;
use App\Models\WhatsAppConversation;
use App\Services\Finance\FinanceBoard;
use App\Services\WhatsApp\WhatsAppConnection;
use App\Support\Roles;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** İnsanlar: the customer's people on the brand page; their chats belong to the brand and payment goes to its person. */
final class BrandPeopleTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_person_added_to_the_brand_takes_their_chat_to_the_brand_and_payment_is_asked_from_its_person(): void
    {
        $this->seed(RoleAndPermissionSeeder::class);
        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole(Roles::ADMIN);
        $this->actingAs($admin);
        $brand = Brand::factory()->create(['name' => 'Akasya']);
        app(WhatsAppConnection::class)->save($admin, [
            'waba_id' => '111111111', 'phone_number_id' => '222222222', 'business_phone' => '905388610288', 'business_context' => 'Ajans',
            'access_token' => 'test-access-token', 'app_secret' => 'test-app-secret', 'verify_token' => 'test-verify-token-12345',
            'enabled' => true, 'automatic_suggestions' => false,
        ]);
        $chat = WhatsAppConversation::query()->create(['integration_id' => app(WhatsAppConnection::class)->integration()->id, 'phone_number_id' => 'p1',
            'contact_id' => '905321112233', 'contact_name' => 'Merve', 'last_message_at' => now()]);
        $this->assertNull($chat->customer_id);

        $card = Livewire::test(BrandPeople::class, ['brandId' => $brand->id])->assertSee('Kimse eklenmedi')
            ->set('name', 'Merve Kaya')->set('title', 'Muhasebe')->set('phone', '123')->set('about', 'payment')->call('add')->assertHasErrors('phone')
            ->set('phone', '0532 111 22 33')->call('add')->assertHasNoErrors()->assertSee('Merve Kaya')->assertSee('Muhasebe')->assertSee('Ödeme');
        $person = CustomerContact::query()->sole();
        $this->assertSame([$brand->customer_id, 'payment'], [$person->customer_id, $person->about]);
        $this->assertSame($brand->customer_id, $chat->fresh()->customer_id, 'the chat of that number is the brand\'s now');

        $agreement = Agreement::query()->create(['brand_id' => $brand->id, 'customer_id' => $brand->customer_id, 'kind' => 'monthly', 'plan' => 'auto', 'status' => 'active',
            'fee' => 14000, 'due_day' => 5, 'starts_on' => '2026-10-01']);
        $this->assertSame('905321112233', app(FinanceBoard::class)->phoneOf($agreement));
        $agreement->forceFill(['party_phone' => '0533 444 55 66'])->save();
        $this->assertSame('905334445566', app(FinanceBoard::class)->phoneOf($agreement), 'a phone written on the job still wins');

        $card->call('remove', $person->id)->assertSee('Kimse eklenmedi');
        $this->assertSame(0, CustomerContact::query()->count());
    }
}
