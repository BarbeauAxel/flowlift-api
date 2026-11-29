<?php

namespace App\Services\Time;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use DateTimeZone;

/**
 * Calculs de dates dans le fuseau d'un utilisateur, à un instant « maintenant » donné (UserCalendar en C#). Une
 * date locale est un CarbonImmutable à minuit, dans ce fuseau. Le serveur reste en UTC : toute notion de jour,
 * d'« aujourd'hui » ou de semaine (lundi-dimanche) passe par ici.
 */
final readonly class UserCalendar
{
    public function __construct(public DateTimeZone $timeZone, private CarbonImmutable $now) {}

    /** Aujourd'hui, en date locale. */
    public function today(): CarbonImmutable
    {
        return $this->toLocalDate($this->now);
    }

    /** Date locale (minuit, dans le fuseau) d'un instant. */
    public function toLocalDate(DateTimeInterface $instant): CarbonImmutable
    {
        return CarbonImmutable::instance($instant)->setTimezone($this->timeZone)->startOfDay();
    }

    /**
     * Instant UTC du début (minuit local) de $date, changements d'heure compris : là où minuit n'existe pas (passage
     * à l'heure d'été à minuit), c'est la première heure qui existe ce jour-là.
     */
    public function startOf(DateTimeInterface $date): CarbonImmutable
    {
        $day = CarbonImmutable::instance($date);

        return (new CarbonImmutable($day->format('Y-m-d').' 00:00:00', $this->timeZone))->utc();
    }

    /**
     * [début, fin[ en UTC des jours locaux $first à $last inclus.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public function range(DateTimeInterface $first, DateTimeInterface $last): array
    {
        return [$this->startOf($first), $this->startOf(CarbonImmutable::instance($last)->addDay())];
    }

    /** Lundi de la semaine qui contient $date (date locale). */
    public function weekStart(DateTimeInterface $date): CarbonImmutable
    {
        $day = CarbonImmutable::instance($date);

        return $day->subDays(($day->dayOfWeek + 6) % 7)->startOfDay();
    }

    /**
     * Semaine lundi-dimanche qui contient $date, en UTC : [lundi 0 h, lundi suivant 0 h[.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public function weekRange(DateTimeInterface $date): array
    {
        $monday = $this->weekStart($date);

        return $this->range($monday, $monday->addDays(6));
    }
}
