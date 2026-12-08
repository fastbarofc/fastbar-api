<?php

namespace Tests\Regressao;

use App\Models\Payable;

/** Financeiro: contas a pagar, contas a receber, acerto do evento e relatório do contador. */
class FinanceiroTest extends RegressaoTestCase
{
    public function test_conta_a_pagar_nova_ja_entra_aprovada_e_em_aberto(): void
    {
        $this->postJson('/api/payables', ['description' => 'Gelo', 'amount' => 350.50, 'due_date' => '2026-06-10'])
            ->assertCreated();

        $payable = Payable::sole();
        $this->assertSame('approved', $payable->approval_status);
        $this->assertSame($this->user->id, $payable->approved_by);
        $this->assertNull($payable->paid_at);

        $this->getJson('/api/payables?situation=open')
            ->assertOk()
            ->assertJsonPath('pagination.total', 1)
            ->assertJsonPath('summary.open.amount', 350.5);
    }

    public function test_conta_a_pagar_exige_descricao_valor_e_vencimento(): void
    {
        $this->postJson('/api/payables', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['description', 'amount', 'due_date']);

        $this->postJson('/api/payables', ['description' => 'X', 'amount' => -1, 'due_date' => '2026-06-10'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['amount']);
    }

    public function test_bv_aguardando_aprovacao_nao_pode_ser_pago(): void
    {
        $event = $this->evento();
        $bv = Payable::create(['description' => 'BV', 'amount' => 500, 'due_date' => '2026-06-10', 'category' => 'bv', 'approval_status' => 'pending', 'event_id' => $event->id]);

        $this->postJson("/api/payables/{$bv->id}/settle", ['paid_at' => '2026-06-10', 'paid_amount' => 500])
            ->assertStatus(422);
        $this->assertNull($bv->fresh()->paid_at);

        $this->postJson("/api/payables/{$bv->id}/approve")->assertOk();
        $this->postJson("/api/payables/{$bv->id}/settle", ['paid_at' => '2026-06-10', 'paid_amount' => 480])->assertOk();

        $bv->refresh();
        $this->assertSame('paid', $bv->status);
        $this->assertEquals(480, $bv->paid_amount);
    }

    public function test_baixa_e_reabertura_da_conta_a_pagar(): void
    {
        $payable = Payable::create(['description' => 'Bartender', 'amount' => 200, 'due_date' => '2026-06-10', 'approval_status' => 'approved']);

        $this->postJson("/api/payables/{$payable->id}/settle", [])->assertStatus(422)->assertJsonValidationErrors(['paid_at', 'paid_amount']);
        $this->postJson("/api/payables/{$payable->id}/settle", ['paid_at' => '2026-06-11', 'paid_amount' => 200])->assertOk();

        $this->getJson('/api/payables')
            ->assertJsonPath('summary.paid.count', 1)
            ->assertJsonPath('summary.paid.amount', 200)
            ->assertJsonPath('summary.open.count', 0);

        $this->postJson("/api/payables/{$payable->id}/reopen")->assertOk();
        $payable->refresh();
        $this->assertSame('pending', $payable->status);
        $this->assertNull($payable->paid_at);
        $this->assertNull($payable->paid_amount);
    }

    public function test_conta_rejeitada_fica_fora_do_acerto_do_evento(): void
    {
        $event = $this->evento();
        Payable::create(['description' => 'Rejeitada', 'amount' => 999, 'due_date' => '2026-06-10', 'approval_status' => 'rejected', 'event_id' => $event->id]);
        Payable::create(['description' => 'Mão de obra', 'amount' => 3000, 'due_date' => '2026-06-10', 'approval_status' => 'approved', 'category' => 'mao_de_obra', 'event_id' => $event->id]);

        $this->getJson("/api/payables/event-settlement/{$event->id}")
            ->assertOk()
            ->assertJsonPath('costs.planned', 3000)
            ->assertJsonPath('result.planned', 7000)
            ->assertJsonPath('result.planned_margin', 70);
    }

    public function test_acerto_do_evento_soma_recebido_e_pago(): void
    {
        $event = $this->evento();
        $paga = $this->parcela($event, 4000);
        $this->parcela($event, 6000, '2026-06-10');
        $this->postJson("/api/receivables/{$paga->id}/settle", ['paid_at' => '2026-05-10', 'received_amount' => 4000, 'payment_method_id' => $this->pix()->id])->assertOk();

        $custo = Payable::create(['description' => 'Gelo', 'amount' => 1000, 'due_date' => '2026-06-10', 'approval_status' => 'approved', 'event_id' => $event->id]);
        $this->postJson("/api/payables/{$custo->id}/settle", ['paid_at' => '2026-06-11', 'paid_amount' => 1000])->assertOk();

        $this->getJson("/api/payables/event-settlement/{$event->id}")
            ->assertOk()
            ->assertJsonPath('revenue.contract', 10000)
            ->assertJsonPath('revenue.billed', 10000)
            ->assertJsonPath('revenue.received', 4000)
            ->assertJsonPath('revenue.open', 6000)
            ->assertJsonPath('costs.paid', 1000)
            ->assertJsonPath('result.real', 3000);
    }

    public function test_baixa_da_conta_a_receber_exige_forma_de_pagamento_e_pode_ser_desfeita(): void
    {
        $parcela = $this->parcela($this->evento(), 2500);

        $this->postJson("/api/receivables/{$parcela->id}/settle", ['paid_at' => '2026-05-10', 'received_amount' => 2500])
            ->assertStatus(422)->assertJsonValidationErrors(['payment_method_id']);

        $this->postJson("/api/receivables/{$parcela->id}/settle", ['paid_at' => '2026-05-10', 'received_amount' => 2500, 'payment_method_id' => $this->pix()->id])->assertOk();
        $this->assertSame('paid', $parcela->fresh()->status);

        $this->postJson("/api/receivables/{$parcela->id}/reopen")->assertOk();
        $parcela->refresh();
        $this->assertSame('pending', $parcela->status);
        $this->assertNull($parcela->paid_at);
    }

    public function test_relatorio_do_contador_usa_a_data_da_baixa(): void
    {
        $event = $this->evento();
        $maio = $this->parcela($event, 1000, '2026-04-01');
        $junho = $this->parcela($event, 2000, '2026-04-01');
        $this->postJson("/api/receivables/{$maio->id}/settle", ['paid_at' => '2026-05-20', 'received_amount' => 1000, 'payment_method_id' => $this->pix()->id])->assertOk();
        $this->postJson("/api/receivables/{$junho->id}/settle", ['paid_at' => '2026-06-02', 'received_amount' => 2000, 'payment_method_id' => $this->pix()->id])->assertOk();

        $custo = Payable::create(['description' => 'Gelo', 'amount' => 300, 'due_date' => '2026-06-30', 'approval_status' => 'approved', 'category' => 'compra']);
        $this->postJson("/api/payables/{$custo->id}/settle", ['paid_at' => '2026-05-25', 'paid_amount' => 300])->assertOk();

        $this->getJson('/api/payables/monthly-report?month=2026-05')
            ->assertOk()
            ->assertJsonPath('totals.in', 1000)
            ->assertJsonPath('totals.out', 300)
            ->assertJsonPath('totals.balance', 700)
            ->assertJsonPath('out_by_category.0.key', 'compra');

        $this->getJson('/api/payables/monthly-report?month=maio')->assertStatus(422);
    }
}
