<?php
namespace Tests\Feature;

use App\Models\{Ticket, Location, Order};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Http, Mail, Schema};
use Tests\TestCase;

class TmpCheckoutNowTest extends TestCase
{
    use RefreshDatabase;

    private function make(): array
    {
        Http::fake(); Mail::fake(); DB::statement("set session sql_mode=''");
        $loc = Location::create(['name' => 'L', 'slug' => 'l', 'address' => 'a']);
        $cat = DB::table('categories')->insertGetId(['name' => 'c'] + (Schema::hasColumn('categories','slug') ? ['slug'=>'c'] : []));
        $t = Ticket::create(['category_id' => $cat, 'name' => 'G', 'price' => 100000, 'status' => 'active', 'description' => 'd']);
        $t->locations()->attach($loc->id);
        return [$t, ['checkout_now' => 1, 'ticket_id' => $t->id, 'location_id' => $loc->id, 'booking_date' => now()->addDay()->toDateString(),
            'customer_name' => 'A', 'customer_phone' => '0900000000', 'customer_email' => 'a@example.com', 'payment_method' => 'cod', 'quantity' => 2]];
    }

    public function test_page_renders(): void
    {
        [$t] = $this->make();
        $html = $this->get('/booking/nhap-thong-tin/'.$t->id)->assertOk()->getContent();
        file_put_contents(getenv('OUT'), $html);
    }
    public function test_cod_completes_in_one_submit(): void
    {
        [, $d] = $this->make();
        $this->post('/booking/xac-nhan', $d)->assertRedirect(route('home'))->assertSessionHas('cod_success')->assertSessionMissing('cart');
        $this->assertSame(1, Order::count()); $this->assertSame(2, (int) Order::first()->quantity);
    }
    public function test_banking_goes_to_qr(): void
    {
        [, $d] = $this->make();
        $this->post('/booking/xac-nhan', ['payment_method' => 'banking'] + $d)->assertRedirect(route('payment.banking', Order::first()->id));
    }
    public function test_failure_leaves_no_cart(): void
    {
        [, $d] = $this->make();
        $this->from('/x')->post('/booking/xac-nhan', ['payment_method' => 'wallet'] + $d)->assertRedirect('/x')->assertSessionHas('error')->assertSessionMissing('cart');
        $this->assertSame(0, Order::count());
    }
    public function test_existing_cart_is_not_auto_paid(): void
    {
        [, $d] = $this->make();
        $this->withSession(['cart' => ['old' => ['id' => 1, 'quantity' => 1, 'price' => 1]]])->post('/booking/xac-nhan', $d)->assertRedirect(route('cart.index'));
        $this->assertSame(0, Order::count()); $this->assertCount(2, session('cart'));
    }
}
