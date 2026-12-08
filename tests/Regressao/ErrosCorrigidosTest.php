<?php

namespace Tests\Regressao;

use App\Models\Client;
use App\Models\EventType;
use App\Models\User;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

/**
 * Um teste para cada erro já corrigido (achado no histórico do git).
 * Regra do André: todo erro corrigido ganha um teste novo aqui.
 * Os erros corrigidos que já tinham teste próprio ficam em tests/Feature,
 * que também faz parte do pacote de regressão.
 */
class ErrosCorrigidosTest extends RegressaoTestCase
{
    /** Kennedy, 9f40993: as migrations quebravam num banco novo (Planejamento). */
    public function test_banco_novo_sobe_com_todas_as_tabelas_do_planejamento(): void
    {
        $this->assertTrue(Schema::hasTable('app_settings'));
        $this->assertTrue(Schema::hasTable('event_labor_attendances'));
    }

    /** Kennedy, 9f40993: a declaração do relatório de mão de obra citava a empresa do Parthenon. */
    public function test_declaracao_de_mao_de_obra_cita_a_fast_bar(): void
    {
        $header = File::get(resource_path('views/pdfs/labor-financial-report-header.blade.php'));

        $this->assertStringContainsString('26.282.057/0001-14', $header);
        $this->assertStringNotContainsStringIgnoringCase('parthenon', $header);
    }

    /** 6b73e2d: o tipo de evento aparecia como "Comporativo". */
    public function test_tipo_de_evento_corporativo_escrito_certo(): void
    {
        $this->assertFalse(EventType::where('name', 'Comporativo')->exists());
        $this->assertTrue(EventType::where('name', 'Corporativo')->exists());
    }

    /** b142a45: excluir o cliente deixava o login dele ativo. */
    public function test_excluir_cliente_apaga_o_login_dele(): void
    {
        $login = User::factory()->create();
        $client = Client::create(['name' => 'Cliente com login', 'type' => 'pf', 'user_id' => $login->id]);

        $this->deleteJson("/api/clients/{$client->id}")->assertNoContent();

        $this->assertSoftDeleted($client);
        $this->assertSoftDeleted($login);
    }

    /** 37021a3: e-mail de cliente excluído não podia ser usado de novo. */
    public function test_email_de_cliente_excluido_pode_ser_cadastrado_de_novo(): void
    {
        Client::create(['name' => 'Antigo', 'type' => 'pf', 'email' => 'repetido@teste.com'])->delete();

        $this->postJson('/api/clients', ['name' => 'Novo', 'type' => 'pf', 'email' => 'repetido@teste.com', 'phone_1' => '41999990000'])
            ->assertJsonMissingValidationErrors(['email']);
    }

    /** O mesmo e-mail de um cliente ativo continua bloqueado. */
    public function test_email_de_cliente_ativo_continua_bloqueado(): void
    {
        Client::create(['name' => 'Ativo', 'type' => 'pf', 'email' => 'ativo@teste.com']);

        $this->postJson('/api/clients', ['name' => 'Novo', 'type' => 'pf', 'email' => 'ativo@teste.com', 'phone_1' => '41999990000'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['email']);
    }

    /** 2026-12-08: gerar o contrato quebrava depois do PDF (a versão do contrato usa uuid e o documento só aceitava número). */
    public function test_documento_do_contrato_guarda_a_versao_com_uuid(): void
    {
        $event = $this->evento();
        $uuid = (string) \Illuminate\Support\Str::uuid();

        $document = \App\Services\EventDocumentService::record($event, 'contrato', null, 'contract', $uuid);

        $this->assertNotNull($document);
        $this->assertSame($uuid, $document->fresh()->source_id);
    }

    /** 2026-12-08: no aditivo de cardápio com o plano inteiro, os drinks do plano entravam desmarcados e sumiam do aditivo e do contrato. */
    public function test_aditivo_com_plano_inteiro_marca_os_drinks_inclusive_os_que_ja_estavam_desmarcados(): void
    {
        $event = $this->evento();
        $plan = \App\Models\Kit::create(['name' => 'Plano Fast']);
        $mojito = \App\Models\Product::create(['name' => 'Mojito']);
        $gin = \App\Models\Product::create(['name' => 'Gin tônica']);
        $plan->products()->attach($mojito, ['ordination' => 1]);
        $plan->products()->attach($gin, ['ordination' => 2]);
        $menu = app(\App\Services\EventDrinkMenuService::class);

        // Na tela do menu do evento a pasta entra com os drinks desmarcados (como no Parthenon)
        $folder = $menu->addFolder($event->id, $plan);
        $this->assertSame([], collect($menu->drinks($event->id))->pluck('name')->all());

        // No aditivo, o plano inteiro escolhido marca todos
        $menu->addFolder($event->id, $plan, selected: true);
        $this->assertSame(['Mojito', 'Gin tônica'], collect($menu->drinks($event->id))->pluck('name')->all());
        $this->assertSame(1, \App\Models\EventKit::where('event_id', $event->id)->count());
        $this->assertSame($folder->id, \App\Models\EventKit::where('event_id', $event->id)->value('id'));
    }
}
