<?php

declare(strict_types=1);

namespace App\EventListener;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\Security\Http\Event\LogoutEvent;

/**
 * A flash message for the login page (the auth layout), after the firewall has invalidated the session. The source
 * has this listener as a method of its demo app controller; here it is a class of its own, so the controller stays
 * within the method count of the Mago lint rules the UXor package installs.
 */
final class LogoutNoticeListener
{
    #[AsEventListener(event: LogoutEvent::class, dispatcher: 'security.event_dispatcher.main', priority: -100)]
    public function onLogout(LogoutEvent $event): void
    {
        $session = $event->getRequest()->getSession();
        if ($session instanceof FlashBagAwareSessionInterface) {
            $session->getFlashBag()->add('info', 'You are signed out.');
        }
    }
}
