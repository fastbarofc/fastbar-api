<?php

namespace Tests\Regressao;

use App\Models\Client;
use App\Models\Event;
use App\Models\Payable;
use App\Models\Receivable;
use OwenIt\Auditing\Models\Audit;

/**
 * Exclusões: tudo o que se exclui no sistema vai para a lixeira (soft delete),
 * some das listas e dos totais, e fica registrado no histórico.
 */
class ExclusoesTest extends RegressaoTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['audit.console' => true]); // grava o histórico também durante os testes
    }

    public function test_excluir_conta_a_pagar_tira_da_lista_e_dos_totais_sem_apagar_de_vez(): void
    {
        $fica = Payable::create(['description' => 'Fica', 'amount' => 100, 'due_date' => '2026-06-10', 'approval_status' => 'approved']);
        $sai = Payable::create(['description' => 'Sai', 'amount' => 900, 'due_date' => '2026-06-10', 'approval_status' => 'approved']);

        $this->deleteJson("/api/payables/{$sai->id}")->assertOk();

        $this->assertSoftDeleted($sai);
        $this->assertNotSoftDeleted($fica);
        $this->getJson('/api/payables')
            ->assertJsonPath('pagination.total', 1)
            ->assertJsonPath('data.0.description', 'Fica')
            ->assertJsonPath('summary.open.amount', 100);
        $this->assertTrue(Audit::where('auditable_type', Payable::class)->where('auditable_id', $sai->id)->where('event', 'deleted')->exists());
    }

    public function test_excluir_parcela_tira_do_acerto_do_evento(): void
    {
        $event = $this->evento();
        $this->parcela($event, 4000);
        $sai = $this->parcela($event, 6000);

        $this->deleteJson("/api/receivables/{$sai->id}")->assertOk();

        $this->assertSoftDeleted($sai);
        $this->getJson("/api/payables/event-settlement/{$event->id}")
            ->assertJsonPath('revenue.billed', 4000)
            ->assertJsonPath('revenue.not_billed', 6000);
        $this->assertTrue(Audit::where('auditable_type', Receivable::class)->where('auditable_id', $sai->id)->where('event', 'deleted')->exists());
    }

    public function test_excluir_evento_vai_para_a_lixeira_e_mantem_o_financeiro(): void
    {
        $event = $this->evento();
        $parcela = $this->parcela($event, 5000);

        $this->deleteJson("/api/events/{$event->id}")->assertNoContent();

        $this->assertSoftDeleted($event);
        $this->assertNotSoftDeleted($parcela);
        $this->assertSame(1, Event::withTrashed()->whereKey($event->id)->count());
        $this->assertTrue(Audit::where('auditable_type', Event::class)->where('auditable_id', $event->id)->where('event', 'deleted')->exists());
    }

    public function test_excluir_cliente_vai_para_a_lixeira_e_nao_apaga_os_eventos(): void
    {
        $event = $this->evento();
        $client = Client::findOrFail($event->client_id);

        $this->deleteJson("/api/clients/{$client->id}")->assertNoContent();

        $this->assertSoftDeleted($client);
        $this->assertNotSoftDeleted($event);
    }

    public function test_excluir_algo_que_nao_existe_responde_404(): void
    {
        $this->deleteJson('/api/payables/999999')->assertNotFound();
        $this->deleteJson('/api/receivables/999999')->assertNotFound();
        $this->deleteJson('/api/events/999999')->assertNotFound();
    }
}
