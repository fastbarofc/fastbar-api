<?php

namespace Tests\Regressao;

use App\Http\Middleware\Admin;
use App\Models\Client;
use App\Models\Event;
use App\Models\EventPlace;
use App\Models\EventStatus;
use App\Models\PaymentMethod;
use App\Models\Receivable;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Base do pacote de regressão (npm run test:regressao).
 * Roda sempre num banco simulado: a proteção em Tests\CreatesApplication
 * recusa qualquer banco que não seja local e de teste.
 */
abstract class RegressaoTestCase extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(Admin::class);
        $this->user = User::factory()->create();
        $this->user->roles()->attach(Role::where('name', 'Admin')->value('id'));
        $this->actingAs($this->user, 'api');
    }

    protected function evento(string $status = 'Fechado', array $attributes = []): Event
    {
        return Event::create($attributes + [
            'name' => 'Casamento Teste',
            'is_draft' => false,
            'date' => '2026-06-15',
            'event_place_id' => EventPlace::firstOrCreate(['name' => 'Espaço Teste'])->id,
            'event_status_id' => EventStatus::where('name', $status)->value('id'),
            'client_id' => Client::firstOrCreate(['name' => 'Cliente Teste', 'type' => 'pf'])->id,
            'total_value' => 10000,
        ]);
    }

    protected function pix(): PaymentMethod
    {
        return PaymentMethod::firstOrCreate(['name' => 'PIX']);
    }

    protected function parcela(Event $event, float $amount, string $due = '2026-05-10'): Receivable
    {
        return Receivable::create([
            'description' => "Parcela {$event->name}",
            'amount' => $amount,
            'due_date' => $due,
            'status' => 'pending',
            'payment_method_id' => $this->pix()->id,
            'receivableable_id' => $event->id,
            'receivableable_type' => Event::class,
        ]);
    }
}
