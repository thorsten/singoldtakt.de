<?php

declare(strict_types=1);

namespace App\Monitoring;

use DateTimeImmutable;
use DateTimeZone;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;

/**
 * Mails the admin when the collector is stale, at most every six hours. Pattern taken over from Singoldstrom.
 */
final readonly class AdminNotifier
{
    private const int THROTTLE_SECONDS = 6 * 3600;

    public function __construct(
        private MailerInterface $mailer,
        #[Autowire(service: 'cache.monitoring')]
        private CacheItemPoolInterface $cache,
        private ClockInterface $clock,
        private LoggerInterface $logger,
        #[Autowire(env: 'ADMIN_EMAIL')]
        private string $adminEmail,
        #[Autowire(env: 'MAILER_FROM')]
        private string $from,
        #[Autowire('%app.timezone%')]
        private string $timezone,
    ) {}

    public function notifyStale(?DateTimeImmutable $lastSuccess, int $staleAfterMinutes): void
    {
        $since = null === $lastSuccess
            ? 'Es gibt noch keinen erfolgreichen Abruf.'
            : 'Letzter erfolgreicher Abruf: '
            . $lastSuccess->setTimezone(new DateTimeZone($this->timezone))->format('d.m.Y H:i')
            . ' Uhr.';

        $this->send(
            'collector-stale',
            'SingoldTakt: Sammler veraltet',
            sprintf(
                "Der Sammler hat seit mehr als %d Minuten keine Abfahrtstafel der Bahn abgerufen.\n%s\n\n"
                . 'Siehe Tabelle fetch_log (HTTP-Status je Abruf).',
                $staleAfterMinutes,
                $since,
            ),
        );
    }

    private function send(string $key, string $subject, string $text): void
    {
        $item = $this->cache->getItem('admin-notifier-' . $key);
        if ($item->isHit() || '' === $this->adminEmail) {
            return;
        }

        try {
            $this->mailer->send(
                new Email()
                    ->from($this->from)
                    ->to($this->adminEmail)
                    ->subject($subject)
                    ->text($text),
            );
        } catch (TransportExceptionInterface $exception) {
            $this->logger->error('Admin notification failed: ' . $exception->getMessage());

            return;
        }

        $item->set($this->clock->now()->getTimestamp());
        $item->expiresAfter(self::THROTTLE_SECONDS);
        $this->cache->save($item);
    }
}
