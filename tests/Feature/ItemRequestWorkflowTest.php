<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Item;
use App\Models\ItemRequest;
use App\Models\Transaction;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ItemRequestWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private User $staff;
    private User $admin;
    private Item $itemA;
    private Item $itemB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->staff = User::factory()->create(['role' => 'staff']);
        $this->admin = User::factory()->create(['role' => 'admin']);

        $category = Category::create(['name' => 'Analgesik']);
        $unit = Unit::create(['name' => 'Strip', 'symbol' => 'strip']);

        $this->itemA = Item::create([
            'code' => 'OBT-001',
            'name' => 'Paracetamol 500mg',
            'category_id' => $category->id,
            'unit_id' => $unit->id,
            'stock' => 100,
            'reserved_stock' => 0,
            'price' => 5000,
        ]);

        $this->itemB = Item::create([
            'code' => 'OBT-002',
            'name' => 'Amoxicillin 500mg',
            'category_id' => $category->id,
            'unit_id' => $unit->id,
            'stock' => 50,
            'reserved_stock' => 0,
            'price' => 12000,
        ]);
    }

    public function test_full_multi_item_partial_approval_prepare_and_handover_workflow(): void
    {
        // 1. Staff submits multi-item urgent request
        $response = $this->actingAs($this->staff)->post(route('item-requests.store'), [
            'type' => 'out',
            'priority' => 'urgent',
            'department' => 'Etalase Depan',
            'reason' => 'Kebutuhan stok etalase pagi',
            'items' => [
                ['item_id' => $this->itemA->id, 'quantity' => 20, 'notes' => 'Prioritas'],
                ['item_id' => $this->itemB->id, 'quantity' => 10, 'notes' => null],
            ],
        ]);

        $itemRequest = ItemRequest::with('items')->first();
        $this->assertNotNull($itemRequest);
        $this->assertStringStartsWith('REQ-', $itemRequest->request_code);
        $this->assertEquals('urgent', $itemRequest->priority);
        $this->assertEquals(ItemRequest::STATUS_PENDING, $itemRequest->status);
        $this->assertCount(2, $itemRequest->items);
        $response->assertRedirect(route('item-requests.show', $itemRequest->id));

        $detailA = $itemRequest->items->where('item_id', $this->itemA->id)->first();
        $detailB = $itemRequest->items->where('item_id', $this->itemB->id)->first();

        // 2. Admin performs partial approval (A: 15 of 20, B: 10 of 10)
        $this->actingAs($this->admin)
            ->post(route('item-requests.approve', $itemRequest->id), [
                'approved_quantities' => [
                    $detailA->id => 15,
                    $detailB->id => 10,
                ],
                'approval_note' => 'Paracetamol dibatasi 15 strip',
            ])
            ->assertRedirect(route('item-requests.show', $itemRequest->id));

        $itemRequest->refresh();
        $this->itemA->refresh();
        $this->itemB->refresh();

        $this->assertEquals(ItemRequest::STATUS_PARTIALLY_APPROVED, $itemRequest->status);
        // Stock fisik belum terpotong, tapi reserved_stock bertambah
        $this->assertEquals(100, $this->itemA->stock);
        $this->assertEquals(15, $this->itemA->reserved_stock);
        $this->assertEquals(85, $this->itemA->available_stock);
        $this->assertEquals(10, $this->itemB->reserved_stock);

        // 3. Admin prepares with Batch FEFO
        $this->actingAs($this->admin)
            ->post(route('item-requests.prepare', $itemRequest->id), [
                'batches' => [
                    $detailA->id => ['batch_number' => 'B-PARA-26', 'expired_at' => '2027-12-31'],
                    $detailB->id => ['batch_number' => 'B-AMOX-26', 'expired_at' => '2027-06-30'],
                ],
                'prepare_note' => 'Siap di meja serah terima',
            ])
            ->assertRedirect(route('item-requests.show', $itemRequest->id));

        $itemRequest->refresh();
        $this->assertEquals(ItemRequest::STATUS_READY, $itemRequest->status);
        $this->assertEquals('B-PARA-26', $detailA->fresh()->batch_number);

        // 4. Staff confirms handover -> completed, stock deducted, reserved_stock released, transactions created
        $this->actingAs($this->staff)
            ->post(route('item-requests.complete', $itemRequest->id), [
                'handover_note' => 'Diterima lengkap oleh staff',
            ])
            ->assertRedirect(route('item-requests.show', $itemRequest->id));

        $itemRequest->refresh();
        $this->itemA->refresh();
        $this->itemB->refresh();

        $this->assertEquals(ItemRequest::STATUS_COMPLETED, $itemRequest->status);
        $this->assertEquals(85, $this->itemA->stock);
        $this->assertEquals(0, $this->itemA->reserved_stock);
        $this->assertEquals(40, $this->itemB->stock);
        $this->assertEquals(0, $this->itemB->reserved_stock);
        $this->assertEquals(2, Transaction::count());
        $this->assertEquals(4, $itemRequest->logs()->count());
    }

    public function test_staff_can_cancel_pending_request_and_admin_can_reject(): void
    {
        $this->actingAs($this->staff)->post(route('item-requests.store'), [
            'type' => 'out',
            'priority' => 'normal',
            'reason' => 'Salah input',
            'items' => [['item_id' => $this->itemA->id, 'quantity' => 5]],
        ]);

        $req1 = ItemRequest::first();
        $this->actingAs($this->staff)
            ->post(route('item-requests.cancel', $req1->id))
            ->assertRedirect(route('item-requests.show', $req1->id));

        $this->assertEquals(ItemRequest::STATUS_CANCELLED, $req1->fresh()->status);

        $this->actingAs($this->staff)->post(route('item-requests.store'), [
            'type' => 'out',
            'priority' => 'normal',
            'reason' => 'Permintaan kedua',
            'items' => [['item_id' => $this->itemA->id, 'quantity' => 5]],
        ]);

        $req2 = ItemRequest::latest('id')->first();
        $this->actingAs($this->admin)
            ->post(route('item-requests.reject', $req2->id), [
                'rejection_reason' => 'Stok sedang di-hold untuk resep pasien',
            ])
            ->assertRedirect(route('item-requests.show', $req2->id));

        $this->assertEquals(ItemRequest::STATUS_REJECTED, $req2->fresh()->status);
        $this->assertEquals('Stok sedang di-hold untuk resep pasien', $req2->fresh()->rejection_reason);
    }
}
