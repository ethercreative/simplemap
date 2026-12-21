<?php
/**
 * SimpleMap for Craft CMS
 *
 * @link      https://ethercreative.co.uk
 * @copyright Copyright (c) 2019 Ether Creative
 */

namespace ether\simplemap\models;

use craft\helpers\Json;
use ether\simplemap\enums\GeoService;
use yii\base\BaseObject;

/**
 * Class Parts
 *
 * @author  Ether Creative
 * @package ether\simplemap\models
 */
class Parts extends BaseObject
{

	// Properties
	// =========================================================================

	/** @var string|null The name of the place, e.g. a business or building */
	public ?string $name = '';

	/** @var string|null */
	public ?string $number = '';

	/** @var string|null */
	public ?string $address = '';

	/** @var string|null The second address line, e.g. a suite or unit */
	public ?string $address2 = '';

	/** @var string|null */
	public ?string $city = '';

	/** @var string|null */
	public ?string $postcode = '';

	/** @var string|null */
	public ?string $county = '';

	/** @var string|null */
	public ?string $state = '';

	/** @var string|null */
	public ?string $country = '';

	/** @var string|null The ISO 3166-1 alpha-2 country code, e.g. GB */
	public ?string $countryCode = '';

	/** @var string|null The state or region code, e.g. WI for Wisconsin */
	public ?string $stateCode = '';

	/** @var string|null */
	public ?string $planet = 'Earth';

	/** @var string|null */
	public ?string $system = 'the Solar System';

	/** @var string|null */
	public ?string $arm = 'Orion Arm';

	/** @var string|null */
	public ?string $galaxy = 'Milky Way';

	/** @var string|null */
	public ?string $group = 'the Local Group';

	/** @var string|null */
	public ?string $cluster = 'Virgo Cluster';

	/** @var string|null */
	public ?string $supercluster = 'Laniakea Supercluster';

	// Methods
	// =========================================================================

	public function __construct ($parts = null, string $service = null)
	{
		parent::__construct();

		if ($parts === null)
			return $this;

		if (is_string($parts))
			$parts = Json::decodeIfJson($parts);

		switch ($service)
		{
			case GeoService::Nominatim:
				$this->_nominatim($parts);
				break;
			case GeoService::Mapbox:
				$this->_mapbox($parts);
				break;
			case GeoService::GoogleMaps:
				$this->_google($parts);
				break;
			case GeoService::Here:
				$this->_here($parts);
				break;
			default:
				$this->_fromArray($parts);
		}
	}

	public function getStreetAddress (): string
	{
		return $this->address;
	}

	// Methods: Private
	// -------------------------------------------------------------------------

	/**
	 * Parse Nominatim parts
	 *
	 * @param array $parts
	 */
	private function _nominatim (array $parts)
	{
		// Add any missing values
		$keys = [
			'house_number',
			'address29',
			'type',
			'pedestrian',
			'footway',
			'path',
			'road',
			'neighbourhood',
			'suburb',
			'village',
			'town',
			'city_district',
			'city',
			'postcode',
			'county',
			'state_district',
			'state',
			'country',
		];

		foreach ($keys as $key)
			if (!array_key_exists($key, $parts))
				$parts[$key] = null;

		$this->number = $this->_join([
			$parts['house_number'],
			$parts['address29'],
			in_array($parts['type'], [
				'pedestrian',
				'footway',
				'path',
				'road',
				'neighbourhood',
				'suburb',
				'village',
				'town',
				'city_district',
				'city',
			]) ? $parts[$parts['type']] : null,
		]);

		$this->address = $this->_join([
			$parts['pedestrian'],
			$parts['footway'],
			$parts['path'],
			$parts['road'],
			$parts['neighbourhood'],
			$parts['suburb'],
		]);

		$this->city = $this->_join([
			$parts['village'],
			$parts['town'],
			$parts['city_district'],
			$parts['city'],
		]);

		$this->postcode = $parts['postcode'];
		$this->county = $parts['county'];

		$this->state = $this->_join([
			$parts['state_district'],
			$parts['state'],
		]);

		$this->country = $parts['country'];

		$this->countryCode = static::_code($parts['country_code'] ?? null);
		$this->stateCode = static::_subdivisionCode(
			$parts['ISO3166-2-lvl4'] ?? $parts['ISO3166-2-lvl3'] ?? null
		);

		// The result's own name, when it's a named place rather than an
		// address, road or area (whose names are already in the parts)
		$name = $parts['_name'] ?? '';
		$this->name = $name && !in_array($name, array_intersect_key($parts, array_flip($keys)), true)
			? $name
			: '';
	}

	/**
	 * Parse Mapbox parts
	 *
	 * @param array $parts
	 */
	private function _mapbox (array $parts)
	{
		$type = $parts['place_type'][0] ?? null;

		$parts = array_reduce(
			$parts['context'] ?? [],
			function ($a, $part) {
				$key     = explode('.', $part['id'])[0];
				$a[$key] = $part['text'];
				$a[$key . '_short'] = $part['short_code'] ?? null;

				return $a;
			},
			[
				'number' => $parts['address'] ?? null,
				$type => $parts['text'] ?? null,
				$type . '_short' => $parts['properties']['short_code'] ?? null,
			]
		);

		$this->number   = $parts['number'] ?? null;
		$this->address  = $parts['address'] ?? null;
		$this->city     = $parts['place'] ?? null;
		$this->postcode = $parts['postcode'] ?? null;
		$this->county   = $parts['district'] ?? null;
		$this->state    = $parts['region'] ?? null;
		$this->country  = $parts['country'] ?? null;

		$this->countryCode = static::_code($parts['country_short'] ?? null);
		$this->stateCode   = static::_subdivisionCode($parts['region_short'] ?? null);
	}

	/**
	 * Parse Google parts
	 *
	 * @param $parts
	 */
	private function _google ($parts)
	{
		if (!$this->_isAssoc($parts))
			$parts = static::reduceGoogleComponents($parts);

		foreach (PartsLegacy::$legacyKeys as $key)
			if (!array_key_exists($key, $parts))
				$parts[$key] = '';

		$isStored = array_key_exists('number', $parts);

		$this->name = $parts['name'] ?? '';

		$this->number = $parts['number'] ?? $this->_join([
			$parts['premise'],
			$parts['street_number'],
		]);

		// Stored parts from before address2 have the subpremise in the number
		$this->address2 = $parts['address2'] ?? ($isStored ? '' : $parts['subpremise']);

		$this->address = $parts['address'] ?? $this->_join([
			$parts['route'],
			$parts['neighborhood'],
			$parts['sublocality_level_5'],
			$parts['sublocality_level_4'],
			$parts['sublocality_level_3'],
			$parts['sublocality_level_2'],
			$parts['sublocality_level_1'],
			$parts['sublocality'],
		]);

		$this->city = $parts['city'] ?? $this->_join([
			$parts['postal_town'],
			$parts['locality'],
		]);

		$this->postcode = $parts['postcode'] ?? $parts['postal_code'] ?? $parts['postal_code_prefix'];
		$this->county = $parts['county'] ?? $parts['administrative_area_level_2'];
		$this->state = $parts['state'] ?? $parts['administrative_area_level_1'];
		$this->country = $parts['country'];

		$this->countryCode = $parts['countryCode'] ?? static::_code($parts['country_short'] ?? null);
		$this->stateCode = $parts['stateCode'] ?? ($parts['administrative_area_level_1_short'] ?? '');
	}

	/**
	 * Parse Here parts
	 *
	 * @param $parts
	 */
	private function _here ($parts)
	{
		$parts = array_merge(
			$parts,
			array_reduce($parts['additionalData'], function ($a, $b) {
				$a[$b['key']] = $b['value'];
				return $a;
			}, [])
		);

		$this->number   = $parts['number'];
		$this->address  = $this->_join([
			$parts['street'],
			$parts['district'],
		]);
		$this->city     = $parts['city'];
		$this->postcode = $parts['postalCode'];
		$this->county   = $parts['CountyName'] ?? $parts['county'];
		$this->state    = $parts['StateName'] ?? $parts['state'];
		$this->country  = $parts['CountryName'] ?? $parts['country'];
	}

	// Methods: Helpers
	// -------------------------------------------------------------------------

	/**
	 * Determines if the given array of parts contains legacy data
	 *
	 * @param array|null $parts
	 *
	 * @return bool
	 */
	public static function isLegacy (array $parts = null): bool
	{
		if ($parts === null)
			return false;

		$keys = PartsLegacy::$legacyKeys;

		unset($keys[array_search('country', $keys)]);

		foreach ($keys as $key)
			if (isset($parts[$key]) || array_key_exists($key, $parts))
				return true;

		return false;
	}

	/**
	 * Reduces Google's address components to a map of type => long name, plus
	 * type_short => short name (e.g. country_short => GB)
	 *
	 * @param array $components
	 *
	 * @return array
	 */
	public static function reduceGoogleComponents (array $components): array
	{
		return array_reduce(
			$components,
			function ($a, $part) {
				$key = $part['types'][0];
				$a[$key] = $part['long_name'];
				$a[$key . '_short'] = $part['short_name'] ?? null;

				return $a;
			},
			[]
		);
	}

	/**
	 * Upper-cases a country code
	 */
	private static function _code (?string $code): string
	{
		return $code ? strtoupper($code) : '';
	}

	/**
	 * Returns the subdivision part of an ISO 3166-2 code, e.g. US-WI => WI
	 */
	private static function _subdivisionCode (?string $code): string
	{
		if (!$code)
			return '';

		$code = strtoupper($code);

		return str_contains($code, '-') ? substr($code, strpos($code, '-') + 1) : $code;
	}

	/**
	 * Filters and joins the given array
	 *
	 * @param array $parts
	 *
	 * @return string
	 */
	private function _join (array $parts): string
	{
		return implode(', ', array_filter($parts));
	}

	/**
	 * Populates Parts from the given array
	 *
	 * @param array $parts
	 */
	private function _fromArray (array $parts)
	{
		$this->name     = $parts['name'] ?? '';
		$this->number   = $parts['number'] ?? '';
		$this->address  = $parts['address'] ?? '';
		$this->address2 = $parts['address2'] ?? '';
		$this->city     = $parts['city'] ?? '';
		$this->postcode = $parts['postcode'] ?? '';
		$this->county   = $parts['county'] ?? '';
		$this->state    = $parts['state'] ?? '';
		$this->country  = $parts['country'] ?? '';

		$this->countryCode = $parts['countryCode'] ?? '';
		$this->stateCode   = $parts['stateCode'] ?? '';
	}

	/**
	 * Returns true if the given array is associative
	 *
	 * @param array $arr
	 *
	 * @return bool
	 */
	protected function _isAssoc (array $arr): bool
	{
		if ([] === $arr) return false;
		return array_keys($arr) !== range(0, count($arr) - 1);
	}

}
