<?php
/**
 * Notify plugin (NataPHP).
 *
 * Shared notification delivery (in-app, email, web push, SMS, WhatsApp) with outbox fallback.
 *
 * @package Notify
 */
namespace Notify\WhatsApp;

/**
 * A message someone wrote to the business number, as metadata: who, when,
 * what kind and what it answers. The text of a text message is handed over
 * through text(), for what the app does at once (answer it, classify it), but
 * it is not a property and never serialized, so an app that stores these
 * never stores what people wrote by accident. Media is never read.
 */
final class InboundMessage {

    /**
     * The text of a text message (never serialized).
     *
     * @var string|null
     */
    private ?string $_text;

    /**
     * Constructor.
     *
     * @param string $messageId The provider's id of the message.
     * @param string $from The sender in E.164 ("+351…").
     * @param string $type Kind (text, image, audio, button, interactive, reaction…).
     * @param int|null $occurredAt Unix time it was sent.
     * @param string|null $contextMessageId The id of our message it replies to, when it is a reply.
     * @param string|null $phoneNumberId The business number that received it.
     * @param string|null $buttonPayload When a button was tapped (a template's quick reply, or an interactive reply button), the payload we gave it.
     * @param string|null $buttonText The tapped button's label (our own text, never something typed).
     * @param string|null $text The text of a text message (see text()).
     */
    public function __construct(
        public readonly string $messageId,
        public readonly string $from,
        public readonly string $type,
        public readonly ?int $occurredAt = null,
        public readonly ?string $contextMessageId = null,
        public readonly ?string $phoneNumberId = null,
        public readonly ?string $buttonPayload = null,
        public readonly ?string $buttonText = null,
        ?string $text = null,
    ) {
        $this->_text = $text;
    }

    /**
     * The text of a text message, for what the app does with it at once.
     *
     * @return string|null Text, or null for any other kind.
     */
    public function text(): ?string {
        return $this->_text;
    }

    /**
     * Serialized without the text.
     *
     * @return array<string,mixed> Metadata.
     */
    public function __serialize(): array {
        $data = get_object_vars($this);
        unset($data['_text']);

        return $data;
    }

    /**
     * Rebuilt without the text.
     *
     * @param array<string,mixed> $data Metadata.
     * @return void
     */
    public function __unserialize(array $data): void {
        foreach ($data as $name => $value) {
            $this->{$name} = $value;
        }
        $this->_text = null;
    }

    /**
     * Whether a button was tapped (rather than something written or sent).
     *
     * @return bool True for a button reply.
     */
    public function isButton(): bool {
        return $this->buttonPayload !== null && $this->buttonPayload !== '';
    }

}
