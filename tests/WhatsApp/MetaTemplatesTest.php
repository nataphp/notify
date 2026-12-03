<?php
/**
 * Notify plugin (NataPHP).
 *
 * @package Notify
 */
namespace Notify\Test\WhatsApp;

use Notify\Core\NonRetryableChannelException;
use Notify\Messaging\DeliveryError;
use Notify\Sms\Http\HttpResponse;
use Notify\Test\Support\RecordingTransport;
use Notify\WhatsApp\Provider\MetaTemplates;
use PHPUnit\Framework\TestCase;

/**
 * The template definitions as Meta wants them, and the management API calls.
 */
final class MetaTemplatesTest extends TestCase {

    /**
     * A fake token.
     */
    private const TOKEN = 'EAAG-secret-template-token-1234567890';

    /**
     * Settings of the meta provider.
     *
     * @return array<string,string> Settings.
     */
    private function _config(): array {
        return ['token' => self::TOKEN, 'wabaId' => '102290129340398', 'graphVersion' => 'v25.0'];
    }

    /**
     * A reminder with three quick replies, and a confirmation with a URL button.
     */
    public function testDefinition(): void {
        $reminder = MetaTemplates::definition([
            'name' => 'lembrete_vespera',
            'language' => 'pt_PT',
            'category' => 'utility',
            'body' => 'Lembrete da sua marcação em {{1}}: {{2}}.',
            'examples' => ['Salão Rosa', 'terça-feira, 5 de janeiro'],
            'footer' => 'Mensagem automática',
            'quick_replies' => ['Confirmo', 'Cancelar'],
        ]);

        $this->assertSame('UTILITY', $reminder['category']);
        $this->assertSame(['body_text' => [['Salão Rosa', 'terça-feira, 5 de janeiro']]], $reminder['components'][0]['example']);
        $this->assertSame(['type' => 'FOOTER', 'text' => 'Mensagem automática'], $reminder['components'][1]);
        $this->assertSame([['type' => 'QUICK_REPLY', 'text' => 'Confirmo'], ['type' => 'QUICK_REPLY', 'text' => 'Cancelar']], $reminder['components'][2]['buttons']);

        $confirmation = MetaTemplates::definition([
            'name' => 'confirmacao_marcacao',
            'language' => 'pt_PT',
            'category' => 'UTILITY',
            'body' => 'Confirmada em {{1}}.',
            'url_button' => ['text' => 'Ver marcação', 'url' => 'https://marcarte.pt/m/{{1}}', 'example' => 'https://marcarte.pt/m/AB12CD34'],
        ]);
        $this->assertSame([['type' => 'URL', 'text' => 'Ver marcação', 'url' => 'https://marcarte.pt/m/{{1}}', 'example' => ['https://marcarte.pt/m/AB12CD34']]], $confirmation['components'][1]['buttons']);
    }

    /**
     * Submitting posts to the account's message_templates, the token only in the header.
     */
    public function testCreateAndList(): void {
        $http = new RecordingTransport([
            new HttpResponse(200, '{"id":"594425479261596","status":"PENDING","category":"UTILITY"}'),
            new HttpResponse(200, '{"data":[{"name":"lembrete_vespera","language":"pt_PT","status":"APPROVED","category":"UTILITY","id":"1"}]}'),
        ]);
        $templates = new MetaTemplates($this->_config(), $http);

        $this->assertSame(['id' => '594425479261596', 'status' => 'PENDING', 'category' => 'UTILITY'], $templates->create(['name' => 'x']));
        $this->assertSame('POST', $http->requests[0]['method']);
        $this->assertSame('https://graph.facebook.com/v25.0/102290129340398/message_templates', $http->requests[0]['url']);
        $this->assertStringNotContainsString(self::TOKEN, $http->requests[0]['url']);
        $this->assertSame([['name' => 'lembrete_vespera', 'language' => 'pt_PT', 'status' => 'APPROVED', 'category' => 'UTILITY']], $templates->all());
        $this->assertNull($http->requests[1]['body']);
    }

    /**
     * A refusal never carries the token.
     */
    public function testRefusalWithoutToken(): void {
        $http = new RecordingTransport([new HttpResponse(400, '{"error":{"message":"Invalid parameter ' . self::TOKEN . '","code":100,"error_user_msg":"Body has a variable at the end"}}')]);
        try {
            (new MetaTemplates($this->_config(), $http))->create(['name' => 'x']);
            $this->fail('A refusal was accepted.');
        } catch (NonRetryableChannelException $exception) {
            $this->assertSame(DeliveryError::REJECTED, $exception->reason);
            $this->assertStringNotContainsString(self::TOKEN, $exception->getMessage());
            $this->assertStringContainsString('variable at the end', $exception->getMessage());
        }
    }

}
