<?php

namespace Tests\Feature\Monitoring;

use App\Models\Tenant;
use App\Models\User;
use App\Support\Monitoring\ErrorTrackingScrubber;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Sentry\Breadcrumb;
use Sentry\ClientBuilder;
use Sentry\Event;
use Sentry\ExceptionDataBag;
use Sentry\Frame;
use Sentry\Options;
use Sentry\SentrySdk;
use Sentry\Serializer\PayloadSerializer;
use Sentry\Stacktrace;
use Sentry\Tracing\Span;
use Sentry\Transport\Result;
use Sentry\Transport\ResultStatus;
use Sentry\Transport\TransportInterface;
use Sentry\UserDataBag;
use Tests\TestCase;

/**
 * TASK-091: nenhum dado pessoal sai da aplicação rumo ao Sentry; apenas
 * usuário e empresa por ID.
 */
class ErrorTrackingScrubberTest extends TestCase
{
    use RefreshDatabase;

    private const PERSONAL_DATA = [
        'Maria da Silva',
        'maria@example.com',
        '(11) 98765-4321',
        '11987654321',
        '123.456.789-09',
        'senha-secreta',
        'sessao-cookie-valor',
        'tok3n-de-convite-abcdefghijklmnopqrstuvwxyz0123',
    ];

    public function test_sending_is_disabled_outside_production(): void
    {
        $this->assertNotSame('production', app()->environment());
        $this->assertNull(config('sentry.dsn'));
        $this->assertFalse(config('sentry.send_default_pii'));
        $this->assertSame('none', config('sentry.max_request_body_size'));
        $this->assertFalse(config('sentry.breadcrumbs.sql_bindings'));
        $this->assertFalse(config('sentry.tracing.sql_bindings'));
        $this->assertFalse(config('sentry.breadcrumbs.logs'));
    }

    public function test_error_event_keeps_only_user_and_tenant_ids(): void
    {
        [$tenant, $user] = $this->tenantUser();

        $event = $this->eventFullOfPersonalData();

        $scrubbed = app(TenantContext::class)->run(
            $tenant,
            fn (): ?Event => ErrorTrackingScrubber::beforeSend($event),
        );

        $this->assertSame((string) $user->id, $scrubbed->getUser()?->getId());
        $this->assertNull($scrubbed->getUser()?->getEmail());
        $this->assertNull($scrubbed->getUser()?->getIpAddress());
        $this->assertSame((string) $tenant->id, $scrubbed->getTags()['tenant_id']);
        $this->assertSame([
            'method' => 'POST',
            'url' => 'https://agenda.example.test/convite/[redigido]',
        ], $scrubbed->getRequest());
        $this->assertSame([], $scrubbed->getExtra());

        $this->assertPayloadHasNoPersonalData($scrubbed);
    }

    public function test_tenant_falls_back_to_the_user_company_outside_a_tenant_route(): void
    {
        [$tenant] = $this->tenantUser();

        $scrubbed = ErrorTrackingScrubber::beforeSend(Event::createEvent());

        $this->assertSame((string) $tenant->id, $scrubbed->getTags()['tenant_id']);
    }

    public function test_guest_event_has_no_user(): void
    {
        $scrubbed = ErrorTrackingScrubber::beforeSend($this->eventFullOfPersonalData());

        $this->assertNull($scrubbed->getUser());
        $this->assertArrayNotHasKey('tenant_id', $scrubbed->getTags());
        $this->assertPayloadHasNoPersonalData($scrubbed);
    }

    public function test_transaction_spans_are_scrubbed(): void
    {
        $span = new Span;
        $span->setDescription('GET https://api.example.test/clientes/maria@example.com?token=abc&phone=11987654321');
        $span->setData([
            'url' => 'https://api.example.test/confirmar-agendamento/x/1/tok3n-de-convite-abcdefghijklmnopqrstuvwxyz0123',
            'http.query' => 'email=maria@example.com',
            'db.system' => 'postgresql',
        ]);

        $transaction = Event::createTransaction();
        $transaction->setSpans([$span]);
        $transaction->setRequest(['method' => 'GET', 'url' => 'https://agenda.example.test/painel/x?cpf=123.456.789-09']);

        $scrubbed = ErrorTrackingScrubber::beforeSendTransaction($transaction);

        $this->assertSame('GET https://api.example.test/clientes/[e-mail]', $span->getDescription());
        $this->assertSame([
            'url' => 'https://api.example.test/confirmar-agendamento/[redigido]',
            'http.query' => null,
            'db.system' => 'postgresql',
        ], $span->getData());
        $this->assertPayloadHasNoPersonalData($scrubbed);
    }

    public function test_free_text_redaction(): void
    {
        $sql = 'SQLSTATE[23505]: Unique violation: 7 ERROR: duplicate key value violates unique constraint '
            .'"customers_tenant_id_phone_unique" DETAIL: Key (tenant_id, phone)=(4, 11987654321) already exists. '
            .'(Connection: pgsql, Host: 127.0.0.1, Port: 5432, Database: barber, SQL: insert into "customers" '
            .'("name", "email") values (Maria da Silva, maria@example.com))';

        $clean = ErrorTrackingScrubber::scrubText($sql);

        $this->assertStringContainsString('customers_tenant_id_phone_unique', $clean);
        $this->assertStringContainsString('Key (tenant_id, phone)=([redigido])', $clean);
        $this->assertStringEndsWith('SQL: [redigido])', $clean);
        $this->assertStringNotContainsString('Maria', $clean);
        $this->assertStringNotContainsString('11987654321', $clean);

        $this->assertSame(
            'Cliente [e-mail], fone [número], CPF [número], CNPJ [número], Bearer [redigido]',
            ErrorTrackingScrubber::scrubText('Cliente maria@example.com, fone (11) 98765-4321, CPF 123.456.789-09, CNPJ 12.345.678/0001-90, Bearer abc.def'),
        );

        // IDs, datas e horários continuam legíveis para o diagnóstico.
        $this->assertSame(
            'Agendamento 1234 em 2026-12-13 10:00:00 falhou',
            ErrorTrackingScrubber::scrubText('Agendamento 1234 em 2026-12-13 10:00:00 falhou'),
        );
    }

    public function test_sensitive_paths_and_query_strings_are_redacted(): void
    {
        $this->assertSame(
            'https://agenda.example.test/confirmar-agendamento/[redigido]',
            ErrorTrackingScrubber::redactUrl('https://agenda.example.test/confirmar-agendamento/loja/12/abcdef?x=1'),
        );
        $this->assertSame(
            '/admin/password-reset/[redigido]',
            ErrorTrackingScrubber::redactUrl('/admin/password-reset/reset?token=abc&email=maria@example.com'),
        );
        $this->assertSame(
            '/painel/{tenant:slug}/clientes',
            ErrorTrackingScrubber::redactUrl('/painel/{tenant:slug}/clientes'),
        );
    }

    public function test_reported_exception_reaches_sentry_scrubbed(): void
    {
        [$tenant, $user] = $this->tenantUser();

        $transport = new class implements TransportInterface
        {
            /** @var list<Event> */
            public array $events = [];

            public function send(Event $event): Result
            {
                $this->events[] = $event;

                return new Result(ResultStatus::success(), $event);
            }

            public function close(?int $timeout = null): Result
            {
                return new Result(ResultStatus::success());
            }
        };

        $client = ClientBuilder::create([
            'dsn' => 'https://public@sentry.example.test/1',
            'send_default_pii' => config('sentry.send_default_pii'),
            'max_request_body_size' => config('sentry.max_request_body_size'),
            'before_send' => config('sentry.before_send'),
            'before_breadcrumb' => config('sentry.before_breadcrumb'),
        ])->setTransport($transport)->getClient();

        SentrySdk::getCurrentHub()->bindClient($client);

        try {
            app(TenantContext::class)->run($tenant, function (): void {
                report(new RuntimeException('Falha ao avisar maria@example.com no (11) 98765-4321'));
            });
        } finally {
            SentrySdk::getCurrentHub()->bindClient(ClientBuilder::create([])->getClient());
        }

        $this->assertCount(1, $transport->events);

        $event = $transport->events[0];
        $this->assertSame((string) $user->id, $event->getUser()?->getId());
        $this->assertSame((string) $tenant->id, $event->getTags()['tenant_id']);
        $this->assertSame('Falha ao avisar [e-mail] no [número]', $event->getExceptions()[0]->getValue());
        $this->assertPayloadHasNoPersonalData($event);
    }

    /**
     * @return array{Tenant, User}
     */
    private function tenantUser(): array
    {
        $tenant = Tenant::factory()->create();
        $user = User::factory()->forTenant($tenant)->create([
            'name' => 'Maria da Silva',
            'email' => 'maria@example.com',
        ]);

        $this->actingAs($user);

        return [$tenant, $user];
    }

    private function eventFullOfPersonalData(): Event
    {
        $event = Event::createEvent();
        $event->setMessage('Contato maria@example.com');
        $event->setUser(new UserDataBag('99', 'maria@example.com', '203.0.113.7', 'Maria da Silva'));
        $event->setExtra(['customer' => ['name' => 'Maria da Silva', 'cpf' => '123.456.789-09']]);
        $event->setTags(['phone' => '(11) 98765-4321']);
        $event->setContext('customer', ['name' => 'Maria da Silva']);
        $event->setRequest([
            'method' => 'POST',
            'url' => 'https://agenda.example.test/convite/tok3n-de-convite-abcdefghijklmnopqrstuvwxyz0123?signature=abc',
            'query_string' => 'email=maria@example.com',
            'data' => ['name' => 'Maria da Silva', 'password' => 'senha-secreta'],
            'cookies' => ['session' => 'sessao-cookie-valor'],
            'headers' => ['cookie' => ['sessao-cookie-valor'], 'x-phone' => ['11987654321']],
            'env' => ['REMOTE_ADDR' => '203.0.113.7'],
        ]);
        $event->setExceptions([
            new ExceptionDataBag(
                new RuntimeException('Falha ao salvar o cliente (SQL: insert into customers values (Maria da Silva, maria@example.com))'),
                new Stacktrace([
                    new Frame('store', 'app/Actions/Store.php', 10, null, null, ['name' => 'Maria da Silva', 'password' => 'senha-secreta']),
                ]),
            ),
        ]);
        $event->setBreadcrumb([
            new Breadcrumb('info', 'default', 'log', 'Enviado para (11) 98765-4321', ['to' => 'maria@example.com', 'ms' => 12]),
        ]);

        return $event;
    }

    private function assertPayloadHasNoPersonalData(Event $event): void
    {
        $payload = (new PayloadSerializer(new Options))->serialize($event);

        foreach (self::PERSONAL_DATA as $value) {
            $this->assertStringNotContainsString($value, $payload, "O evento ainda contém: {$value}");
            $this->assertStringNotContainsString(json_encode($value), $payload);
        }

        $this->assertStringNotContainsString('203.0.113.7', $payload);
    }
}
