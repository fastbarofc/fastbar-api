<?php

namespace Tests\Regressao;

use App\Models\Product;
use App\Models\StockMovement;
use App\Models\StockPurchase;
use App\Models\StockPurchaseItem;

/**
 * ARM > estoque de bebidas lido do estoque novo da Fast Bar (o do Pedro, 9bce70d).
 * Antes da junção com a main, o ARM lia as tabelas do estoque antigo do Parthenon, que deixaram de existir.
 */
class ArmEstoqueTest extends RegressaoTestCase
{
    public function test_arm_mostra_o_saldo_no_fim_de_cada_mes_pelo_custo_medio(): void
    {
        $vodka = Product::create(['name' => 'Vodka', 'value' => 50]);
        $purchase = StockPurchase::create(['purchased_at' => '2026-04-10', 'user_id' => $this->user->id]);
        $item = StockPurchaseItem::create(['stock_purchase_id' => $purchase->id, 'product_id' => $vodka->id, 'quantity' => 10, 'unit_price' => 40]);

        $this->move($vodka, StockMovement::TYPE_PURCHASE, 10, '2026-04-10 10:00:00', $item);
        $this->move($vodka, StockMovement::TYPE_EVENT_OUT, -4, '2026-05-15 10:00:00');
        $this->move($vodka, StockMovement::TYPE_EVENT_OUT, -1, '2026-06-02 10:00:00');

        $this->getJson('/api/financial-reports/arm-stock?year=2026&month=5')
            ->assertOk()
            ->assertJsonPath('date', '2026-05-31')
            ->assertJsonPath('prev_date', '2026-04-30')
            ->assertJsonPath('rows.0.name', 'Vodka')
            ->assertJsonPath('rows.0.unit', 40)
            ->assertJsonPath('rows.0.qty', 6)
            ->assertJsonPath('rows.0.prev_qty', 10)
            ->assertJsonPath('rows.0.value', 240)
            ->assertJsonPath('rows.0.prev_value', 400);
    }

    public function test_produto_sem_estoque_nos_dois_meses_nao_aparece(): void
    {
        Product::create(['name' => 'Sem estoque', 'value' => 10]);

        $this->getJson('/api/financial-reports/arm-stock?year=2026&month=5')
            ->assertOk()
            ->assertJsonCount(0, 'rows');
    }

    private function move(Product $product, string $type, float $quantity, string $at, $source = null): void
    {
        $movement = StockMovement::create([
            'product_id' => $product->id,
            'type' => $type,
            'quantity' => $quantity,
            'movementable_type' => $source?->getMorphClass(),
            'movementable_id' => $source?->getKey(),
        ]);
        $movement->forceFill(['created_at' => $at])->save();
    }
}
