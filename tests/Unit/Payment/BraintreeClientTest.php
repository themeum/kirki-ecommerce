<?php

namespace Kirki\Ecommerce\Tests\Unit\Payment;

use Exception;
use Kirki\Ecommerce\Framework\Container;
use Kirki\Ecommerce\Payments\BraintreeClient;
use Kirki\Ecommerce\Payments\BraintreeConstant;
use Kirki\Ecommerce\Payments\BraintreeQuery;
use Kirki\Ecommerce\Payments\BraintreeRejectedException;
use Kirki\Ecommerce\Payments\BraintreeUnknownResultException;
use Kirki\Ecommerce\Tests\Unit\TestCase;

foreach (['BraintreeConstant', 'BraintreeQuery', 'BraintreeRejectedException', 'BraintreeUnknownResultException', 'BraintreeClient'] as $braintree_class) {
    require_once dirname(__DIR__, 3) . '/payments/kirki-ecommerce-braintree/src/' . $braintree_class . '.php';
}

class BraintreeClientTest extends TestCase
{
    const SANDBOX_URL = 'https://payments.sandbox.braintree-api.com/graphql';
    const LIVE_URL = 'https://payments.braintree-api.com/graphql';
    const PUBLIC_KEY = 'pub_key_abc';
    const PRIVATE_KEY = 'priv_key_secret_xyz';
    const NONCE = 'fake-nonce-secret-123';

    const TRANSACTION_FRAGMENT = 'fragment KirkiBraintreeTransaction on Transaction';
    const REFUND_FRAGMENT = 'fragment KirkiBraintreeRefund on Refund';

    /** @var array<int, array<string, mixed>> */
    public $http_calls = [];

    /** @var int */
    public $status = 200;

    /** @var mixed */
    public $body = [];

    /** @var Exception|null */
    public $throw = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->http_calls = [];
        $this->status = 200;
        $this->body = ['data' => ['node' => ['id' => 'tx-1']]];
        $this->throw = null;
        $this->bind_fakes();
    }

    protected function tearDown(): void
    {
        $this->http_calls = [];
        $this->throw = null;

        parent::tearDown();
    }

    // Request.

    /**
     * @return array<string, array{0: bool, 1: string}>
     */
    public function environment_provider(): array
    {
        return [
            'sandbox' => [true, static::SANDBOX_URL],
            'live' => [false, static::LIVE_URL],
        ];
    }

    /**
     * @dataProvider environment_provider
     */
    public function test_environment_picks_the_api_url(bool $sandbox, string $url): void
    {
        $this->body = ['data' => ['viewer' => ['merchant' => ['merchantAccounts' => ['edges' => []]]]]];

        $this->make_client($sandbox)->merchant_accounts();

        $this->assertCount(1, $this->http_calls);
        $this->assertSame($url, $this->http_calls[0]['url']);
    }

    public function test_request_is_a_post(): void
    {
        $this->make_client()->get_node('id-1');

        $this->assertSame('POST', $this->http_calls[0]['method']);
    }

    public function test_authorization_header_is_basic_with_the_key_pair(): void
    {
        $this->make_client()->get_node('id-1');

        $this->assertSame('Basic ' . base64_encode(static::PUBLIC_KEY . ':' . static::PRIVATE_KEY), $this->http_calls[0]['headers'][BraintreeConstant::HEADER_AUTHORIZATION]);
    }

    public function test_version_header_is_the_api_version(): void
    {
        $this->make_client()->get_node('id-1');

        $this->assertSame(BraintreeConstant::API_VERSION, $this->http_calls[0]['headers']['Braintree-Version']);
    }

    public function test_user_agent_header_is_not_the_wordpress_default(): void
    {
        $this->make_client()->get_node('id-1');

        $this->assertSame(BraintreeConstant::USER_AGENT, $this->http_calls[0]['headers']['User-Agent']);
    }

    public function test_content_type_goes_through_with_body_and_not_through_with_headers(): void
    {
        $this->make_client()->get_node('id-1');

        // The framework sets a Content-Type header for the body, and a second one from
        // with_headers() would be sent twice.
        $this->assertSame('application/json', $this->http_calls[0]['content_type']);
        $this->assertSame([], preg_grep('/^content-type$/i', array_keys($this->http_calls[0]['headers'])));
    }

    public function test_timeout_is_the_constant(): void
    {
        $this->make_client()->get_node('id-1');

        $this->assertSame(BraintreeConstant::TIMEOUT_SECONDS, $this->http_calls[0]['timeout']);
    }

    public function test_body_is_json_with_query_and_variables(): void
    {
        $this->make_client()->get_node('id-1');

        $body = json_decode($this->http_calls[0]['body'], true);

        $this->assertSame(['query', 'variables'], array_keys($body));
        $this->assertStringContainsString('query KirkiBraintreeNode', $body['query']);
        $this->assertSame(['id' => 'id-1'], $body['variables']);
    }

    public function test_empty_variables_are_a_json_object(): void
    {
        $this->body = ['data' => ['viewer' => ['merchant' => ['merchantAccounts' => ['edges' => []]]]]];

        $this->make_client()->merchant_accounts();

        $this->assertStringContainsString('"variables":{}', $this->http_calls[0]['body']);
    }

    // Fragments.

    /**
     * @return array<string, array{0: callable}>
     */
    public function transaction_calls(): array
    {
        $input = ['paymentMethodId' => static::NONCE];

        return [
            'charge_credit_card' => [fn(BraintreeClient $client) => $client->charge_credit_card($input), 'chargeCreditCard'],
            'charge_payment_method' => [fn(BraintreeClient $client) => $client->charge_payment_method($input), 'chargePaymentMethod'],
            'charge_us_bank_account' => [fn(BraintreeClient $client) => $client->charge_us_bank_account($input), 'chargeUsBankAccount'],
        ];
    }

    /**
     * @dataProvider transaction_calls
     */
    public function test_charge_document_gets_the_transaction_fragment_exactly_once(callable $call, string $mutation): void
    {
        $this->body = ['data' => [$mutation => ['transaction' => ['id' => 'tx-1']]]];

        $call($this->make_client());

        $query = $this->sent_query();
        $this->assertSame(1, substr_count($query, static::TRANSACTION_FRAGMENT));
        $this->assertSame(1, substr_count($query, '...KirkiBraintreeTransaction'));
        $this->assertStringNotContainsString(static::REFUND_FRAGMENT, $query);
    }

    public function test_search_document_gets_the_transaction_fragment_exactly_once(): void
    {
        $this->body = ['data' => ['transactions' => ['edges' => []]]];

        $this->make_client()->find_transactions_by_order_id('7-abc');

        $query = $this->sent_query();
        $this->assertSame(1, substr_count($query, static::TRANSACTION_FRAGMENT));
        $this->assertStringNotContainsString(static::REFUND_FRAGMENT, $query);
    }

    public function test_node_document_gets_both_fragments_exactly_once(): void
    {
        $this->make_client()->get_node('id-1');

        $query = $this->sent_query();
        $this->assertSame(1, substr_count($query, static::TRANSACTION_FRAGMENT));
        $this->assertSame(1, substr_count($query, static::REFUND_FRAGMENT));
    }

    public function test_refund_document_gets_only_the_refund_fragment(): void
    {
        $this->body = ['data' => ['refundTransaction' => ['refund' => ['id' => 'refund-1']]]];

        $this->make_client()->refund_transaction(['transactionId' => 'tx-1']);

        $query = $this->sent_query();
        $this->assertSame(1, substr_count($query, static::REFUND_FRAGMENT));
        $this->assertStringNotContainsString(static::TRANSACTION_FRAGMENT, $query);
    }

    public function test_reverse_document_gets_only_the_refund_fragment(): void
    {
        $this->body = ['data' => ['reverseTransaction' => ['reversal' => ['id' => 'refund-1']]]];

        $this->make_client()->reverse_transaction(['transactionId' => 'tx-1']);

        $query = $this->sent_query();
        $this->assertSame(1, substr_count($query, static::REFUND_FRAGMENT));
        $this->assertStringNotContainsString(static::TRANSACTION_FRAGMENT, $query);
    }

    public function test_merchant_accounts_document_gets_no_fragment(): void
    {
        $this->body = ['data' => ['viewer' => ['merchant' => ['merchantAccounts' => ['edges' => []]]]]];

        $this->make_client()->merchant_accounts();

        $this->assertSame(BraintreeQuery::MERCHANT_ACCOUNTS, $this->sent_query());
        $this->assertStringNotContainsString('fragment ', $this->sent_query());
    }

    public function test_client_token_and_vault_documents_get_no_fragment(): void
    {
        $this->body = ['data' => ['createClientToken' => ['clientToken' => 'token-1']]];
        $this->make_client()->create_client_token('');

        $this->body = ['data' => ['vaultUsBankAccount' => ['paymentMethod' => ['id' => 'pm-1']]]];
        $this->make_client()->vault_us_bank_account(['paymentMethodId' => static::NONCE]);

        $this->assertSame(BraintreeQuery::CREATE_CLIENT_TOKEN, $this->sent_query(0));
        $this->assertSame(BraintreeQuery::VAULT_US_BANK_ACCOUNT, $this->sent_query(1));
    }

    // Methods.

    public function test_merchant_accounts_returns_the_edge_nodes(): void
    {
        $accounts = [
            ['id' => 'acc-1', 'currencyCode' => 'USD', 'isDefault' => true, 'status' => 'ACTIVE'],
            ['id' => 'acc-2', 'currencyCode' => 'EUR', 'isDefault' => false, 'status' => 'ACTIVE'],
        ];
        $this->body = ['data' => ['viewer' => ['merchant' => ['merchantAccounts' => ['edges' => [['node' => $accounts[0]], ['node' => $accounts[1]]]]]]]];

        $this->assertSame($accounts, $this->make_client()->merchant_accounts());
        $this->assertSame(BraintreeQuery::MERCHANT_ACCOUNTS, $this->sent_query());
        $this->assertSame([], $this->sent_variables());
    }

    public function test_merchant_accounts_without_edges_is_unknown(): void
    {
        $this->body = ['data' => ['viewer' => ['merchant' => []]]];

        $this->expectException(BraintreeUnknownResultException::class);

        $this->make_client()->merchant_accounts();
    }

    public function test_create_client_token_with_an_account_sends_its_id(): void
    {
        $this->body = ['data' => ['createClientToken' => ['clientToken' => 'token-1']]];

        $this->assertSame('token-1', $this->make_client()->create_client_token('acc-1'));
        $this->assertSame(['input' => ['clientToken' => ['merchantAccountId' => 'acc-1']]], $this->sent_variables());
    }

    public function test_create_client_token_without_an_account_sends_an_empty_object(): void
    {
        $this->body = ['data' => ['createClientToken' => ['clientToken' => 'token-1']]];

        $this->make_client()->create_client_token('');

        // An empty PHP array would be a JSON list, which GraphQL refuses for this input.
        $this->assertStringContainsString('"input":{"clientToken":{}}', $this->http_calls[0]['body']);
    }

    /**
     * @return array<string, array{0: mixed}>
     */
    public function bad_client_token_provider(): array
    {
        return [
            'empty' => [''],
            'null' => [null],
            'array' => [['a']],
        ];
    }

    /**
     * @dataProvider bad_client_token_provider
     * @param mixed $token
     */
    public function test_create_client_token_without_a_token_is_unknown($token): void
    {
        $this->body = ['data' => ['createClientToken' => ['clientToken' => $token]]];

        $this->expectException(BraintreeUnknownResultException::class);

        $this->make_client()->create_client_token('');
    }

    /**
     * @dataProvider transaction_calls
     */
    public function test_charge_sends_the_input_and_returns_the_transaction(callable $call, string $mutation): void
    {
        $transaction = ['id' => 'tx-1', 'status' => 'SUBMITTED_FOR_SETTLEMENT'];
        $this->body = ['data' => [$mutation => ['transaction' => $transaction]]];

        $this->assertSame($transaction, $call($this->make_client()));
        $this->assertSame(['input' => ['paymentMethodId' => static::NONCE]], $this->sent_variables());
        $this->assertStringContainsString('mutation KirkiBraintree', $this->sent_query());
        $this->assertStringContainsString($mutation . '(input: $input)', $this->sent_query());
    }

    public function test_each_charge_method_sends_its_own_mutation(): void
    {
        $input = ['paymentMethodId' => static::NONCE];
        $client = $this->make_client();

        $this->body = ['data' => ['chargeCreditCard' => ['transaction' => ['id' => 'tx-1']]]];
        $client->charge_credit_card($input);
        $this->body = ['data' => ['chargePaymentMethod' => ['transaction' => ['id' => 'tx-2']]]];
        $client->charge_payment_method($input);
        $this->body = ['data' => ['chargeUsBankAccount' => ['transaction' => ['id' => 'tx-3']]]];
        $client->charge_us_bank_account($input);

        $this->assertStringContainsString('mutation KirkiBraintreeChargeCreditCard', $this->sent_query(0));
        $this->assertStringContainsString('mutation KirkiBraintreeChargePaymentMethod', $this->sent_query(1));
        $this->assertStringContainsString('mutation KirkiBraintreeChargeUsBankAccount', $this->sent_query(2));
    }

    public function test_vault_us_bank_account_returns_the_payload(): void
    {
        $payload = ['paymentMethod' => ['id' => 'pm-1'], 'verification' => ['status' => 'VERIFIED']];
        $this->body = ['data' => ['vaultUsBankAccount' => $payload]];

        $this->assertSame($payload, $this->make_client()->vault_us_bank_account(['paymentMethodId' => static::NONCE]));
        $this->assertSame(['input' => ['paymentMethodId' => static::NONCE]], $this->sent_variables());
    }

    public function test_vault_us_bank_account_without_a_payment_method_is_unknown(): void
    {
        $this->body = ['data' => ['vaultUsBankAccount' => ['paymentMethod' => null, 'verification' => ['status' => 'VERIFIED']]]];

        $this->expectException(BraintreeUnknownResultException::class);

        $this->make_client()->vault_us_bank_account(['paymentMethodId' => static::NONCE]);
    }

    public function test_find_transactions_sends_the_order_id_filter_and_page_size(): void
    {
        $this->body = ['data' => ['transactions' => ['edges' => [['node' => ['id' => 'tx-1']], ['node' => ['id' => 'tx-2']]]]]];

        $result = $this->make_client()->find_transactions_by_order_id('7-abcdef123456');

        $this->assertSame([['id' => 'tx-1'], ['id' => 'tx-2']], $result);
        $this->assertSame(
            ['input' => ['orderId' => ['is' => '7-abcdef123456']], 'first' => BraintreeConstant::SEARCH_PAGE_SIZE],
            $this->sent_variables()
        );
    }

    public function test_find_transactions_with_no_match_returns_an_empty_list(): void
    {
        $this->body = ['data' => ['transactions' => ['edges' => []]]];

        $this->assertSame([], $this->make_client()->find_transactions_by_order_id('7-abcdef123456'));
    }

    public function test_find_transactions_without_edges_is_unknown(): void
    {
        $this->body = ['data' => ['transactions' => null]];

        $this->expectException(BraintreeUnknownResultException::class);

        $this->make_client()->find_transactions_by_order_id('7-abcdef123456');
    }

    public function test_get_node_returns_the_node_array(): void
    {
        $node = ['__typename' => 'Transaction', 'id' => 'tx-1', 'refunds' => []];
        $this->body = ['data' => ['node' => $node]];

        $this->assertSame($node, $this->make_client()->get_node('tx-1'));
        $this->assertSame(['id' => 'tx-1'], $this->sent_variables());
    }

    public function test_get_node_returns_null_when_the_node_is_null(): void
    {
        $this->body = ['data' => ['node' => null]];

        $this->assertNull($this->make_client()->get_node('tx-1'));
    }

    public function test_get_node_without_a_node_key_is_unknown(): void
    {
        $this->body = ['data' => []];

        $this->expectException(BraintreeUnknownResultException::class);

        $this->make_client()->get_node('tx-1');
    }

    public function test_refund_transaction_sends_the_input_and_returns_the_refund(): void
    {
        $refund = ['id' => 'refund-1', 'status' => 'SETTLING'];
        $this->body = ['data' => ['refundTransaction' => ['refund' => $refund]]];

        $this->assertSame($refund, $this->make_client()->refund_transaction(['transactionId' => 'tx-1', 'refund' => ['amount' => '5.00']]));
        $this->assertSame(['input' => ['transactionId' => 'tx-1', 'refund' => ['amount' => '5.00']]], $this->sent_variables());
        $this->assertStringContainsString('mutation KirkiBraintreeRefundTransaction', $this->sent_query());
    }

    public function test_refund_transaction_without_a_refund_id_is_unknown(): void
    {
        $this->body = ['data' => ['refundTransaction' => ['refund' => ['status' => 'SETTLING']]]];

        $this->expectException(BraintreeUnknownResultException::class);

        $this->make_client()->refund_transaction(['transactionId' => 'tx-1']);
    }

    public function test_reverse_transaction_sends_the_input_and_returns_the_reversal(): void
    {
        $reversal = ['__typename' => 'Refund', 'id' => 'refund-1', 'status' => 'SETTLING'];
        $this->body = ['data' => ['reverseTransaction' => ['reversal' => $reversal]]];

        $this->assertSame($reversal, $this->make_client()->reverse_transaction(['transactionId' => 'tx-1']));
        $this->assertSame(['input' => ['transactionId' => 'tx-1']], $this->sent_variables());
        $this->assertStringContainsString('mutation KirkiBraintreeReverseTransaction', $this->sent_query());
    }

    public function test_reverse_transaction_without_a_reversal_id_is_unknown(): void
    {
        $this->body = ['data' => ['reverseTransaction' => ['reversal' => null]]];

        $this->expectException(BraintreeUnknownResultException::class);

        $this->make_client()->reverse_transaction(['transactionId' => 'tx-1']);
    }

    /**
     * @dataProvider transaction_calls
     */
    public function test_charge_answer_without_a_transaction_id_is_unknown(callable $call, string $mutation): void
    {
        foreach ([['transaction' => ['status' => 'SETTLED']], ['transaction' => null], []] as $payload) {
            $this->body = ['data' => [$mutation => $payload]];

            try {
                $call($this->make_client());
                $this->fail('An unknown result was expected.');
            } catch (BraintreeUnknownResultException $e) {
                $this->assertInstanceOf(BraintreeUnknownResultException::class, $e);
            }
        }
    }

    // Outcomes.

    public function test_success_with_data_returns_the_data_part(): void
    {
        $this->body = ['data' => ['node' => ['id' => 'tx-1']]];

        $this->assertSame(['id' => 'tx-1'], $this->make_client()->get_node('tx-1'));
    }

    public function test_empty_errors_list_with_data_is_a_success(): void
    {
        $this->body = ['data' => ['node' => ['id' => 'tx-1']], 'errors' => []];

        $this->assertSame(['id' => 'tx-1'], $this->make_client()->get_node('tx-1'));
    }

    public function test_answer_without_data_is_unknown(): void
    {
        foreach ([[], ['data' => null], ['data' => 'text']] as $body) {
            $this->body = $body;

            try {
                $this->make_client()->get_node('tx-1');
                $this->fail('An unknown result was expected.');
            } catch (BraintreeUnknownResultException $e) {
                $this->assertInstanceOf(BraintreeUnknownResultException::class, $e);
            }
        }
    }

    /**
     * @return array<string, array{0: string}>
     */
    public function rejected_class_provider(): array
    {
        $cases = [];

        foreach (BraintreeConstant::REJECTED_ERROR_CLASSES as $error_class) {
            $cases[$error_class] = [$error_class];
        }

        return $cases;
    }

    /**
     * @dataProvider rejected_class_provider
     */
    public function test_rejected_error_class_throws_rejected_exception(string $error_class): void
    {
        $this->body = ['errors' => [$this->error($error_class, 'Amount must be positive.', '81501')]];

        try {
            $this->make_client()->get_node('tx-1');
            $this->fail('A rejection was expected.');
        } catch (BraintreeRejectedException $e) {
            $this->assertSame('Amount must be positive.', $e->getMessage());
            $this->assertSame($error_class, $e->error_class());
            $this->assertSame('81501', $e->legacy_code());
        }
    }

    public function test_rejection_without_a_legacy_code_has_an_empty_one(): void
    {
        $this->body = ['errors' => [['message' => 'Not found.', 'extensions' => ['errorClass' => 'NOT_FOUND']]]];

        try {
            $this->make_client()->get_node('tx-1');
            $this->fail('A rejection was expected.');
        } catch (BraintreeRejectedException $e) {
            $this->assertSame('', $e->legacy_code());
        }
    }

    public function test_rejection_without_a_message_uses_the_error_class(): void
    {
        $this->body = ['errors' => [['extensions' => ['errorClass' => 'VALIDATION']]]];

        try {
            $this->make_client()->get_node('tx-1');
            $this->fail('A rejection was expected.');
        } catch (BraintreeRejectedException $e) {
            $this->assertSame('VALIDATION', $e->getMessage());
        }
    }

    public function test_rejection_with_several_rejected_errors_reports_the_first(): void
    {
        $this->body = ['errors' => [$this->error('VALIDATION', 'First.', '91506'), $this->error('NOT_FOUND', 'Second.')]];

        try {
            $this->make_client()->get_node('tx-1');
            $this->fail('A rejection was expected.');
        } catch (BraintreeRejectedException $e) {
            $this->assertSame('First.', $e->getMessage());
            $this->assertSame('VALIDATION', $e->error_class());
            $this->assertSame('91506', $e->legacy_code());
        }
    }

    public function test_rejection_with_data_beside_it_is_still_a_rejection(): void
    {
        $this->body = ['data' => ['node' => ['id' => 'tx-1']], 'errors' => [$this->error('VALIDATION')]];

        $this->expectException(BraintreeRejectedException::class);

        $this->make_client()->get_node('tx-1');
    }

    /**
     * @return array<string, array{0: array<int, array<string, mixed>>}>
     */
    public function unknown_errors_provider(): array
    {
        return [
            'internal' => [[$this->error('INTERNAL')]],
            'service availability' => [[$this->error('SERVICE_AVAILABILITY')]],
            'unsupported client' => [[$this->error('UNSUPPORTED_CLIENT')]],
            'unlisted class' => [[$this->error('SOMETHING_NEW')]],
            'missing error class' => [[['message' => 'No class.', 'extensions' => []]]],
            'missing extensions' => [[['message' => 'No extensions.']]],
            'empty error class' => [[$this->error('')]],
            'error that is not an array' => [['Plain text error']],
            'rejected then internal' => [[$this->error('VALIDATION'), $this->error('INTERNAL')]],
            'internal then rejected' => [[$this->error('INTERNAL'), $this->error('VALIDATION')]],
            'rejected then missing class' => [[$this->error('NOT_FOUND'), ['message' => 'No class.']]],
        ];
    }

    /**
     * @dataProvider unknown_errors_provider
     * @param array<int, mixed> $errors
     */
    public function test_errors_that_are_not_all_rejected_throw_unknown(array $errors): void
    {
        $this->body = ['errors' => $errors];

        $this->expectException(BraintreeUnknownResultException::class);

        $this->make_client()->get_node('tx-1');
    }

    public function test_internal_error_with_data_beside_it_is_unknown_and_not_a_success(): void
    {
        $this->body = ['data' => ['node' => ['id' => 'tx-1']], 'errors' => [$this->error('INTERNAL')]];

        $this->expectException(BraintreeUnknownResultException::class);

        $this->make_client()->get_node('tx-1');
    }

    /**
     * @return array<string, array{0: int}>
     */
    public function bad_status_provider(): array
    {
        return ['401' => [401], '429' => [429], '500' => [500], '503' => [503], '201' => [201]];
    }

    /**
     * @dataProvider bad_status_provider
     */
    public function test_status_other_than_200_is_unknown(int $status): void
    {
        $this->status = $status;
        $this->body = ['data' => ['node' => ['id' => 'tx-1']]];

        $this->expectException(BraintreeUnknownResultException::class);

        $this->make_client()->get_node('tx-1');
    }

    /**
     * @dataProvider bad_status_provider
     */
    public function test_status_other_than_200_is_unknown_even_with_a_rejected_error(int $status): void
    {
        $this->status = $status;
        $this->body = ['errors' => [$this->error('AUTHENTICATION', 'Invalid keys.')]];

        $this->expectException(BraintreeUnknownResultException::class);

        $this->make_client()->get_node('tx-1');
    }

    public function test_non_json_body_is_unknown(): void
    {
        $this->body = null;

        $this->expectException(BraintreeUnknownResultException::class);

        $this->make_client()->get_node('tx-1');
    }

    public function test_http_exception_is_unknown(): void
    {
        $this->throw = new Exception('cURL error 28: timed out');

        $this->expectException(BraintreeUnknownResultException::class);

        $this->make_client()->get_node('tx-1');
    }

    // Secrets.

    public function test_no_exception_message_holds_a_secret(): void
    {
        $input = ['paymentMethodId' => static::NONCE];
        $leaky = new Exception('cURL error for ' . static::SANDBOX_URL . ' with Authorization: Basic ' . $this->auth_value() . ' key ' . static::PRIVATE_KEY . ' nonce ' . static::NONCE);

        $scenarios = [
            'rejected' => [200, ['errors' => [$this->error('VALIDATION', 'Amount must be positive.', '81501')]], null],
            'rejected without message' => [200, ['errors' => [['extensions' => ['errorClass' => 'AUTHENTICATION']]]], null],
            'internal error' => [200, ['errors' => [$this->error('INTERNAL', 'Internal ' . static::NONCE)]], null],
            'http 401' => [401, ['errors' => [$this->error('AUTHENTICATION')]], null],
            'http 429' => [429, ['data' => []], null],
            'http 500' => [500, null, null],
            'non json' => [200, null, null],
            'no data' => [200, [], null],
            'no transaction' => [200, ['data' => ['chargeCreditCard' => []]], null],
            'http exception' => [200, [], $leaky],
        ];

        foreach ($scenarios as $name => $scenario) {
            list($this->status, $this->body, $this->throw) = $scenario;

            try {
                $this->make_client()->charge_credit_card($input);
                $this->fail('An exception was expected for ' . $name . '.');
            } catch (Exception $e) {
                $this->assert_message_holds_no_secrets($e->getMessage(), $name);
            }
        }
    }

    public function test_unknown_result_message_is_fixed_text(): void
    {
        $this->throw = new Exception('Basic ' . $this->auth_value());

        try {
            $this->make_client()->get_node('tx-1');
            $this->fail('An unknown result was expected.');
        } catch (BraintreeUnknownResultException $e) {
            $this->assertSame('Braintree gave no clear answer.', $e->getMessage());
        }
    }

    // Helpers.

    /**
     * @return array<string, mixed>
     */
    protected function error(string $error_class, string $message = 'Boom.', ?string $legacy_code = null): array
    {
        $extensions = ['errorClass' => $error_class];

        if ($legacy_code !== null) {
            $extensions['legacyCode'] = $legacy_code;
        }

        return ['message' => $message, 'extensions' => $extensions];
    }

    protected function auth_value(): string
    {
        return base64_encode(static::PUBLIC_KEY . ':' . static::PRIVATE_KEY);
    }

    protected function assert_message_holds_no_secrets(string $message, string $scenario): void
    {
        $this->assertStringNotContainsString(static::PRIVATE_KEY, $message, $scenario);
        $this->assertStringNotContainsString($this->auth_value(), $message, $scenario);
        $this->assertStringNotContainsString('Basic', $message, $scenario);
        $this->assertStringNotContainsString(static::NONCE, $message, $scenario);
        $this->assertStringNotContainsString('braintree-api.com', $message, $scenario);
        $this->assertStringNotContainsString('https://', $message, $scenario);
    }

    protected function sent_query(int $index = 0): string
    {
        return json_decode($this->http_calls[$index]['body'], true)['query'];
    }

    /**
     * @return array<string, mixed>
     */
    protected function sent_variables(int $index = 0): array
    {
        return json_decode($this->http_calls[$index]['body'], true)['variables'];
    }

    protected function make_client(bool $sandbox = true): BraintreeClient
    {
        return new BraintreeClient(static::PUBLIC_KEY, static::PRIVATE_KEY, $sandbox);
    }

    public function record_http_call(string $method, string $url, array $headers, $timeout, string $body, $content_type): void
    {
        $this->http_calls[] = [
            'method' => $method,
            'url' => $url,
            'headers' => $headers,
            'timeout' => $timeout,
            'body' => $body,
            'content_type' => $content_type,
        ];
    }

    public function respond()
    {
        if ($this->throw !== null) {
            throw $this->throw;
        }

        return $this->make_response($this->status, $this->body);
    }

    protected function make_response(int $status, $body)
    {
        return new class($status, $body) {
            protected $status;
            protected $body;

            public function __construct($status, $body)
            {
                $this->status = $status;
                $this->body = $body;
            }

            public function status()
            {
                return $this->status;
            }

            public function json($key = null, $default = null)
            {
                return $this->body;
            }
        };
    }

    protected function bind_fakes(): void
    {
        $test = $this;

        $http = new class($test) {
            protected $test;
            protected $headers = [];
            protected $timeout = null;
            protected $body = '';
            protected $content_type = null;

            public function __construct($test)
            {
                $this->test = $test;
            }

            public function with_headers(array $headers)
            {
                $this->headers = array_merge($this->headers, $headers);

                return $this;
            }

            public function timeout($seconds)
            {
                $this->timeout = $seconds;

                return $this;
            }

            public function with_body($body, $content_type = null)
            {
                $this->body = (string) $body;
                $this->content_type = $content_type;

                return $this;
            }

            public function post(string $url)
            {
                $this->test->record_http_call('POST', $url, $this->headers, $this->timeout, $this->body, $this->content_type);

                return $this->test->respond();
            }
        };

        $container = Container::get_instance();
        $container->instance('app', $container);
        $container->bind('client-request', fn() => $http);

        $this->set_container_instance($container);
    }
}
