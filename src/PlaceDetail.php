<?php

declare(strict_types=1);

namespace InternetData;

use InternetData\Internal\Model\PlaceDetail as WirePlaceDetail;

/**
 * IP Place's row for the address: the place its range serves, such as an airport, a hotel or a campus.
 *
 * Every property the answer carries is set when the object is populated; the whole object is EMPTY
 * (`isEmpty()`) when its flag is false. `latitude` and `longitude` are `null` where the plan leaves
 * the place's own point out or it is not known, never `0.0`.
 */
final class PlaceDetail
{
    public function __construct(
        /**
         * The kind of place the range serves, such as `airport`, `hotel`, `stadium` or `university`.
         * A category the API adds reads as served.
         */
        public readonly ?string $category = null,
        /** The place's name, empty where it is not known or the place moves. */
        public readonly ?string $name = null,
        /** The brand or chain the place belongs to, empty where none is known. */
        public readonly ?string $brand = null,
        /** The place's own latitude, `null` where it is not known or the plan does not include it. */
        public readonly ?float $latitude = null,
        /** The place's own longitude, `null` where it is not known or the plan does not include it. */
        public readonly ?float $longitude = null,
        /** The place's city, or the range's where the place's is not known; empty for a place that moves. */
        public readonly ?string $city = null,
        /** ISO 3166 country code of the place, or of the range where the place's is not known. */
        public readonly ?string $country = null,
        /** An airport's three-letter IATA code, empty for any other place. */
        public readonly ?string $iata = null,
        /** `high` where the range serves the place named, `medium` where it may serve any of an operator's sites. */
        public readonly ?string $confidence = null,
    ) {
    }

    /** True when the API answered `{}`, which means the flag above it is false. */
    public function isEmpty(): bool
    {
        return $this->category === null && $this->name === null && $this->brand === null
            && $this->latitude === null && $this->longitude === null && $this->city === null
            && $this->country === null && $this->iata === null && $this->confidence === null;
    }

    /** @internal */
    public static function fromWire(WirePlaceDetail $w): self
    {
        return new self(
            category: $w->getCategory(),
            name: $w->getName(),
            brand: $w->getBrand(),
            latitude: $w->getLatitude(),
            longitude: $w->getLongitude(),
            city: $w->getCity(),
            country: $w->getCountry(),
            iata: $w->getIata(),
            confidence: $w->getConfidence(),
        );
    }
}
