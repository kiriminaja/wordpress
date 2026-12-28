<?php
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class InstantWebhookRuntimeTest extends TestCase {
    #[Test]
    public function every_official_example_passes_authenticated_routing_and_no_express_writes(): void {
        $examples=json_decode(file_get_contents(__DIR__.'/fixtures/instant-webhook-official-examples.json'),true,512,JSON_THROW_ON_ERROR);
        foreach($examples as $name=>$body) {
            $r=$this->runFixture(array('body'=>$body,'rows'=>array(array('order_id'=>'KA-1','service'=>'gosend','instant_payment_id'=>'PAY-1'))));
            $this->assertSame(200,$r['status'],$name);
            $this->assertCount(1,$r['calls']);
            $this->assertSame($body['method'],$r['calls'][0]['method']);
            $this->assertSame(array(),$r['writes']);
            $this->assertSame(0,$r['payment_calls']);
        }
        foreach(array('processed_packages','courier_pickup','driver_not_found','shipped_packages','canceled_packages','finished_packages') as $method) {
            $r=$this->runFixture(array('body'=>array('method'=>$method,'data'=>array(array('order_id'=>'A')),'payment'=>null),'rows'=>array(array('order_id'=>'A','service'=>'gosend'))));
            $this->assertSame(200,$r['status']);
            $this->assertSame(array(),$r['calls'][0]['payment']);
        }
    }
    private function processedBody(): array {
        return array(
            'method'=>'processed_packages',
            'data'=>array(array('order_id'=>'A','awb'=>'A-AWB','date'=>'2026-10-05T03:12:22Z')),
            'payment'=>array('payment_id'=>'PAY-1','status_code'=>0,'amount'=>12000,'qr_content'=>'fixture-qr','pay_time'=>'2026-10-05T03:12:23.446201Z'),
            'packages'=>array(array('order_id'=>'A','awb'=>'A-AWB','service'=>'gosend','service_type'=>'Instant','status'=>105,'live_tracking_url'=>null,'poly_line'=>'~pfn@c|t`TZw@z@`@')),
        );
    }

    #[Test]
    public function observed_processed_envelope_routes_to_instant_not_express_and_matches_service_casing(): void {
        $body = $this->processedBody();
        $r = $this->runFixture(array('body'=>$body,'rows'=>array(array('order_id'=>'A','service'=>'gosend','instant_payment_id'=>'PAY-1'))));
        $this->assertSame(200, $r['status']);
        $this->assertCount(1, $r['calls']);
        $this->assertSame('processed_packages', $r['calls'][0]['method']);
        $this->assertSame(105, $r['calls'][0]['package']['status']);
        $this->assertSame(0, $r['calls'][0]['payment']['status_code']);
        $this->assertSame(array(), $r['writes']);
        $this->assertSame(0, $r['payment_calls']);
        $this->assertSame(401, $this->runFixture(array('body'=>$body,'token'=>'bad'))['status']);
    }

    #[Test]
    public function driver_assignment_methods_accept_only_their_own_status(): void {
        $rows = array(array('order_id'=>'A','service'=>'gosend','instant_payment_id'=>'PAY-1'));
        foreach (array('courier_pickup'=>array(105,101), 'driver_not_found'=>array(101,105)) as $method => list($code, $wrong)) {
            $body = $this->processedBody();
            $body['method'] = $method;
            $body['packages'][0]['status'] = $code;
            $r = $this->runFixture(array('body'=>$body,'rows'=>$rows));
            $this->assertSame(200, $r['status'], $method);
            $this->assertSame($method, $r['calls'][0]['method']);
            $this->assertSame($code, $r['calls'][0]['package']['status']);
            $body['packages'][0]['status'] = $wrong;
            $r = $this->runFixture(array('body'=>$body,'rows'=>$rows));
            $this->assertSame(400, $r['status'], $method);
            $this->assertSame(array(), $r['calls']);
        }
    }

    #[Test]
    public function grab_alias_matches_only_a_local_grab_express_order(): void {
        $body = $this->processedBody();
        $body['packages'][0]['service'] = 'grab';
        foreach (array('grab_express' => 200, 'gosend' => 400) as $service => $status) {
            $r = $this->runFixture(array('body'=>$body,'rows'=>array(array('order_id'=>'A','service'=>$service,'instant_payment_id'=>'PAY-1'))));
            $this->assertSame($status, $r['status'], $service);
            $this->assertCount(200 === $status ? 1 : 0, $r['calls'], $service);
        }
    }

    #[Test]
    public function processed_rejects_contradictory_supplied_instant_evidence_before_any_write(): void {
        $body = $this->processedBody();
        $cases = array();
        $case=$body; unset($case['packages'][0]['status']); $cases[]=$case;
        $case=$body; $case['packages'][0]['status']=106; $cases[]=$case;
        $case=$body; $case['data'][0]['status']=100; $cases[]=$case;
        $case=$body; $case['packages'][0]['service_type']='sameday'; $cases[]=$case;
        $case=$body; $case['payment']['payment_id']='WRONG'; $cases[]=$case;
        $case=$body; $case['packages'][0]['awb']='OTHER'; $cases[]=$case;
        foreach($cases as $case) {
            $r=$this->runFixture(array('body'=>$case,'rows'=>array(array('order_id'=>'A','service'=>'gosend','instant_payment_id'=>'PAY-1'))));
            $this->assertSame(400,$r['status']);
            $this->assertSame(array(),$r['calls']);
            $this->assertSame(0,$r['payment_calls']);
        }
    }
    private function runFixture(array $input = []): array {
        $output = shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(PLUGIN_DIR . '/tests/fixtures/instant-webhook-runtime.php') . ' ' . escapeshellarg(json_encode($input, JSON_THROW_ON_ERROR)));
        return json_decode((string)$output, true, 512, JSON_THROW_ON_ERROR);
    }

    #[Test]
    public function metadata_is_joined_by_exact_order_id_and_event_timestamp_is_preserved(): void {
        $result = $this->runFixture();
        $this->assertSame(200, $result['status']);
        $this->assertSame('A-AWB', $result['calls'][0]['package']['awb']);
        $this->assertSame('B-AWB', $result['calls'][1]['package']['awb']);
        $this->assertSame('2026-07-30 10:00:00', $result['calls'][0]['package']['shipped_at']);
        $this->assertSame('shipped_packages', $result['calls'][0]['method']);
        $this->assertSame([], $result['writes']);
        $this->assertSame(0, $result['payment_calls']);
    }

    #[Test]
    public function authentication_precedes_all_reads_and_writes(): void {
        $result = $this->runFixture(['token'=>'bad']);
        $this->assertSame(401, $result['status']);
        $this->assertSame(0, $result['reads']);
        $this->assertSame([], $result['calls']);
    }

    #[Test]
    public function mixed_and_unsupported_courier_batches_cannot_fall_through_to_express(): void {
        foreach (['jne', 'borzo'] as $service) {
            $result = $this->runFixture(['rows'=>[['order_id'=>'A', 'service'=>'gosend'], ['order_id'=>'B', 'service'=>$service]]]);
            $this->assertSame(400, $result['status']);
            $this->assertSame([], $result['writes']);
            $this->assertSame([], $result['calls']);
            $this->assertSame(0, $result['payment_calls']);
        }
    }

    #[Test]
    public function unsupported_express_methods_are_rejected_for_instant(): void {
        foreach (['validated_packages', 'returned_packages', 'rejected_packages', 'return_finished_packages'] as $method) {
            $result = $this->runFixture(['body'=>['method'=>$method, 'data'=>[['order_id'=>'A'], ['order_id'=>'B']]]]);
            $this->assertSame(400, $result['status']);
            $this->assertSame([], $result['calls']);
            $this->assertSame([], $result['writes']);
        }
    }

    #[Test]
    public function all_metadata_is_prevalidated_before_the_first_mutation(): void {
        $valid = ['method'=>'finished_packages', 'data'=>[['order_id'=>'A'], ['order_id'=>'B']]];
        $cases = [
            array_merge($valid, ['data'=>[['order_id'=>'A'], ['order_id'=>'A'], ['order_id'=>'B']]]),
            array_merge($valid, ['packages'=>[['order_id'=>'B', 'status'=>105]]]),
            array_merge($valid, ['packages'=>[['order_id'=>'UNKNOWN']]]),
            array_merge($valid, ['packages'=>[['order_id'=>'B'], ['order_id'=>'B']]]),
            array_merge($valid, ['packages'=>'invalid']),
            array_merge($valid, ['data'=>[['order_id'=>'A'], ['order_id'=>'B'], null]]),
            array_merge($valid, ['data'=>[['order_id'=>'A', 'awb'=>'ONE'], ['order_id'=>'B']], 'packages'=>[['order_id'=>'A', 'awb'=>'OTHER']]]),
            array_merge($valid, ['packages'=>[['order_id'=>'B', 'status'=>null]]]),
            array_merge($valid, ['payment'=>'invalid']),
        ];
        foreach ($cases as $body) {
            $result = $this->runFixture(['body'=>$body]);
            $this->assertSame(400, $result['status'], json_encode($body));
            $this->assertSame([], $result['calls']);
        }
    }

    #[Test]
    public function missing_metadata_is_supported_and_unverified_state_is_retryable(): void {
        foreach (['processed_packages', 'shipped_packages', 'canceled_packages', 'finished_packages'] as $method) {
            $result = $this->runFixture(['body'=>['method'=>$method, 'data'=>[['order_id'=>'A'], ['order_id'=>'B']]]]);
            $this->assertSame(200, $result['status']);
            $this->assertCount(2, $result['calls']);
        }
        $this->assertSame(503, $this->runFixture(['fail'=>'B'])['status']);
    }

    #[Test]
    public function repeated_handler_calls_do_not_reuse_old_packages_or_matches(): void {
        $result = $this->runFixture(['repeat'=>[['method'=>'finished_packages'], ['method'=>'finished_packages', 'data'=>[['order_id'=>'A']]]]]);
        $this->assertSame([200, 400, 200], $result['responses']);
        $this->assertCount(3, $result['calls']);
        $this->assertSame('A', $result['calls'][2]['id']);
    }
    #[Test]
    public function real_service_name_and_null_awbs_match_documented_api_contract(): void {
        $body = ['method'=>'shipped_packages', 'data'=>[['order_id'=>'A', 'awb'=>'A-AWB', 'shipped_at'=>'2025-01-02T10:30:00.123456Z'], ['order_id'=>'B', 'awb'=>null]], 'packages'=>[['order_id'=>'B', 'service'=>'grab_express', 'service_type'=>'instant', 'status'=>106, 'awb'=>null], ['order_id'=>'A', 'service'=>'gosend', 'service_type'=>'instant', 'status'=>106, 'awb'=>null]]];
        $r = $this->runFixture(['body'=>$body]);
        $this->assertSame(200, $r['status']);
        $this->assertSame('A-AWB', $r['calls'][0]['package']['awb']);
        $this->assertArrayNotHasKey('awb', $r['calls'][1]['package']);
        $this->assertSame('2025-01-02T10:30:00.123456Z', $r['calls'][0]['package']['shipped_at']);
        $r = $this->runFixture(['body'=>$body, 'rows'=>[['order_id'=>'A', 'service'=>'gosend', 'service_name'=>'same_day', 'service_type'=>'instant'], ['order_id'=>'B', 'service'=>'grab_express']]]);
        $this->assertSame(400, $r['status']);
        $this->assertSame([], $r['calls']);
        $r = $this->runFixture(['body'=>$body, 'rows'=>[['order_id'=>'A', 'service'=>'gosend', 'service_name'=>null, 'service_type'=>'instant'], ['order_id'=>'B', 'service'=>'grab_express']]]);
        $this->assertSame(200, $r['status']);
    }

}
