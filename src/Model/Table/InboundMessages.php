<?php
/**
 * Notify plugin (NataPHP).
 *
 * Shared notification delivery (in-app, email, web push, SMS, WhatsApp) with outbox fallback.
 *
 * @package Notify
 */
namespace Notify\Model\Table;

/**
 * Table of the messages people send to the app's numbers, as metadata only
 * (`notify_inbound_messages`, Notify\Service\InboundLog).
 */
class InboundMessages extends App {
    /**
     * Configure the entity class.
     *
     * @param mixed $config ORM initialization config passed by the framework.
     * @return void
     */
    public function initialize($config) {
        parent::initialize($config);
        $this->entityClass('Notify.InboundMessage');
    }
}
