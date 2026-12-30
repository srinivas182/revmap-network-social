<?php

declare(strict_types=1);

namespace App\Modules\Billing\Tests;

use App\Models\User;
use App\Modules\Billing\Bill;
use App\Modules\Billing\Kind;
use App\Modules\Billing\Payer;
use App\Modules\Billing\Prepaid;
use App\Modules\Billing\Product;
use App\Platform\Http\Middleware\EnsureRecentSignIn;

beforeEach(function (): void {
    $this->hq = User::factory()->create(['is_staff' => true, 'staff_areas' => null]);
    $this->ann = User::factory()->create(['name' => 'Ann Agent']);
    $payer = Payer::query()->create(['user_id' => $this->ann->id, 'name' => 'Ann Agent', 'email' => 'ann@example.test']);
    $this->bill = function (Kind $kind, string $number, string $status = 'paid', int $total = 11000) use ($payer): Bill {
        $bill = Bill::query()->create(['payer_id' => $payer->id, 'user_id' => $this->ann->id, 'kind' => $kind, 'number' => $number, 'status' => $status, 'total' => $total, 'gst' => 1000, 'issued_on' => today(), 'due_on' => today(), 'paid_at' => $status === 'paid' ? now() : null]);
        $bill->lines()->create(['words' => "For {$number}", 'amount' => $total]);

        return $bill;
    };
});

it('has a page for each kind of invoice, with search, status and a file', function (): void {
    ($this->bill)(Kind::Member, 'S-1');
    ($this->bill)(Kind::Early, 'E-1', 'open');
    ($this->bill)(Kind::Listing, 'L-1');
    $seller = ($this->bill)(Kind::Listing, 'L-2');
    $product = Product::query()->create(['kind' => Kind::Listing, 'name' => 'Extended Sale', 'is_on' => true]);
    Prepaid::query()->create(['bill_id' => $seller->id, 'bill_line_id' => $seller->lines()->sole()->id, 'product_id' => $product->id, 'user_id' => $this->ann->id, 'place' => 'x', 'address' => '1 Bay Road', 'back' => '']);
    $numbers = fn (string $address): array => $this->actingAs($this->hq)->get($address)->assertOk()->viewData('page')['props']['bills'];
    $of = fn (string $address): array => array_column($numbers($address), 'number');
    expect($of('/admin/invoices'))->toBe(['L-2', 'L-1', 'E-1', 'S-1'])->and($of('/admin/invoices?kind=subscription'))->toBe(['S-1'])->and($of('/admin/invoices?kind=early'))->toBe(['E-1'])->and($of('/admin/invoices?kind=property'))->toBe(['L-1'])->and($of('/admin/invoices?kind=seller'))->toBe(['L-2'])
        ->and($of('/admin/invoices?state=pending'))->toBe(['E-1'])->and($of('/admin/invoices?search=ann@example'))->toHaveCount(4)->and($of("/admin/invoices?search={$seller->id}&kind=seller"))->toBe(['L-2'])->and($of('/admin/invoices?search=nobody'))->toBe([]);
    expect($this->get('/admin/invoices/download?kind=early')->assertOk()->streamedContent())->toContain('E-1')->not->toContain('L-1');
    // Money that went back has its own line, its own number and its own paper.
    $seller->update(['refunded' => 1000]);
    $seller->refunds()->create(['number' => 'SRE-R9', 'amount' => 1000, 'gst' => 91, 'reason' => 'Unused days', 'status' => 'done']);
    expect($numbers('/admin/invoices?kind=seller')[0]['back'][0])->toMatchArray(['number' => 'SRE-R9', 'cents' => 1000, 'why' => 'Unused days'])
        ->and($this->get('/admin/invoices/download?kind=seller')->streamedContent())->toContain('SRE-R9')->toContain('-10');
    $this->get("/admin/money/{$seller->id}/pdf?refund=SRE-R9")->assertOk()->assertHeader('Content-Disposition', 'attachment; filename="SRE-R9.pdf"');
    $this->get("/admin/money/{$seller->id}/pdf?refund=SRE-R8")->assertNotFound();
    $this->get("/admin/money/{$seller->id}/pdf")->assertOk()->assertHeader('Content-Disposition', 'attachment; filename="L-2.pdf"');
    $this->actingAs($this->ann)->get('/admin/invoices')->assertNotFound();
});

it('sets a founding price that ends by itself', function (): void {
    $early = Product::query()->create(['kind' => Kind::Early, 'name' => 'Annual', 'is_on' => true, 'rule' => ['days' => 365]]);
    $today = Product::today();
    $post = fn (array $more) => $this->withoutMiddleware(EnsureRecentSignIn::class)->actingAs($this->hq)->post("/admin/packages/{$early->id}/prices", ['starts_on' => $today->toDateString(), 'table' => '119', ...$more]);
    $post(['founding' => '79'])->assertSessionHasErrors('until');
    $post(['founding' => '129', 'until' => $today->addMonth()->toDateString()])->assertSessionHasErrors('founding');
    $post(['founding' => '79', 'until' => $today->addMonth()->toDateString()])->assertSessionHasNoErrors();
    expect($early->prices()->reorder('starts_on')->get()->map(fn ($one): array => [$one->starts_on->toDateString(), $one->rows[0]['amount']])->all())->toBe([[$today->toDateString(), 7900], [$today->addMonth()->addDay()->toDateString(), 11900]]);
});
