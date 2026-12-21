import GeoService from '../enums/GeoService';

export default class Parts {

	// Properties
	// =========================================================================

	name     = '';
	number   = '';
	address  = '';
	address2 = '';
	city     = '';
	postcode = '';
	county   = '';
	state    = '';
	country  = '';
	countryCode = '';
	stateCode   = '';

	constructor (parts, service) {
		switch (service) {
			case GeoService.Nominatim:
				this._nominatim(parts);
				break;
			case GeoService.Mapbox:
				this._mapbox(parts);
				break;
			case GeoService.GoogleMaps:
				this._google(parts);
				break;
			case GeoService.Here:
				this._here(parts);
				break;
			default:
				return this;
		}
	}

	/**
	 * Create from existing parts (i.e. from server)
	 *
	 * @param parts
	 * @return {Parts}
	 */
	static from (parts) {
		const p = new Parts();

		p.name     = parts.name || '';
		p.number   = parts.number || '';
		p.address  = parts.address || '';
		p.address2 = parts.address2 || '';
		p.city     = parts.city || '';
		p.postcode = parts.postcode || '';
		p.county   = parts.county || '';
		p.state    = parts.state || '';
		p.country  = parts.country || '';
		p.countryCode = parts.countryCode || '';
		p.stateCode   = parts.stateCode || '';

		return p;
	}

	/**
	 * Reduces Google's address components to type => long name, plus
	 * type_short => short name (e.g. country_short => GB)
	 *
	 * @param {Array} components
	 * @return {Object}
	 */
	static reduceGoogleComponents (components) {
		return components.reduce((a, part) => {
			const key = part.types[0];
			a[key] = part.long_name;
			a[key + '_short'] = part.short_name || '';

			return a;
		}, {});
	}

	// Helpers
	// =========================================================================

	/**
	 * Parse Nominatim parts
	 *
	 * @param parts
	 * @private
	 */
	_nominatim (parts) {
		this.number = this._join([
			parts.house_number,
			parts.address29,
			[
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
			].indexOf(parts.type) === -1 ? parts[parts.type] : null,
		]);

		this.address = this._join([
			parts.pedestrian,
			parts.footway,
			parts.path,
			parts.road,
			parts.neighbourhood,
			parts.suburb,
		]);

		this.city = this._join([
			parts.village,
			parts.town,
			parts.city_district,
			parts.city,
		]);

		this.postcode = parts.postcode;
		this.county = parts.county;

		this.state = this._join([
			parts.state_district,
			parts.state,
		]);

		this.country = parts.country;

		this.countryCode = this._code(parts.country_code);
		this.stateCode = this._subdivisionCode(
			parts['ISO3166-2-lvl4'] || parts['ISO3166-2-lvl3']
		);

		// The result's own name, when it's a named place rather than an
		// address, road or area (whose names are already in the parts)
		const name = parts._name || '';
		const others = [
			'house_number', 'pedestrian', 'footway', 'path', 'road',
			'neighbourhood', 'suburb', 'village', 'town', 'city_district',
			'city', 'postcode', 'county', 'state_district', 'state', 'country',
		].map(k => parts[k]);

		this.name = name && others.indexOf(name) === -1 ? name : '';
	}

	/**
	 * Parse Mapbox parts
	 *
	 * @param parts
	 * @private
	 */
	_mapbox (parts) {
		if (!parts.context) {
			this.number   = null;
			this.address  = null;
			this.city     = null;
			this.postcode = null;
			this.county   = null;
			this.state    = null;
			this.country  = null;
			return;
		}

		const type = parts.place_type[0];

		parts = parts.context.reduce((a, part) => {
			const key = part.id.split('.')[0];
			a[key] = part.text;
			a[key + '_short'] = part.short_code;

			return a;
		}, {
			number: parts.address,
			[type]: parts.text,
			[type + '_short']: parts.properties && parts.properties.short_code,
		});

		this.number   = parts.number;
		this.address  = parts.address;
		this.city     = parts.place;
		this.postcode = parts.postcode;
		this.county   = parts.district;
		this.state    = parts.region;
		this.country  = parts.country;

		this.countryCode = this._code(parts.country_short);
		this.stateCode   = this._subdivisionCode(parts.region_short);
	}

	/**
	 * Parse Google Maps parts
	 *
	 * @param parts
	 * @private
	 */
	_google (parts) {
		if (Array.isArray(parts))
			parts = Parts.reduceGoogleComponents(parts);

		this.number = this._join([
			parts.premise,
			parts.street_number,
		]);

		this.address2 = parts.subpremise || '';

		this.address = this._join([
			parts.route,
			parts.neighborhood,
			parts.sublocality_level_5,
			parts.sublocality_level_4,
			parts.sublocality_level_3,
			parts.sublocality_level_2,
			parts.sublocality_level_1,
			parts.sublocality,
		]);

		this.city = this._join([
			parts.postal_town,
			parts.locality,
		]);

		this.postcode = parts.postal_code || parts.postal_code_prefix;
		this.county = parts.administrative_area_level_2;
		this.state = parts.administrative_area_level_1;
		this.country = parts.country;

		this.countryCode = this._code(parts.country_short);
		this.stateCode = parts.administrative_area_level_1_short || '';
	}

	/**
	 * Parse Here parts
	 *
	 * @param parts
	 * @private
	 */
	_here (parts) {
		parts = {
			...parts,
			...parts.additionalData.reduce((a, b) => {
				a[b.key] = b.value;
				return a;
			}, {}),
		};

		delete parts.additionalData;

		this.number = parts.houseNumber || '';
		this.address = this._join([
			parts.street,
			parts.district,
		]);
		this.city = parts.city || '';
		this.postcode = parts.postalCode || '';
		this.county = parts.CountyName || parts.county || '';
		this.state = parts.StateName || parts.state || '';
		this.country = parts.CountryName || parts.country || '';
	}

	// Helpers
	// =========================================================================

	/**
	 * Filters and joins the given array
	 *
	 * @param {array} parts
	 * @return {string}
	 * @private
	 */
	_join (parts) {
		return parts.filter(Boolean).join(', ');
	}

	/**
	 * Upper-cases a country code
	 *
	 * @param {string|undefined} code
	 * @return {string}
	 * @private
	 */
	_code (code) {
		return code ? code.toUpperCase() : '';
	}

	/**
	 * Returns the subdivision part of an ISO 3166-2 code, e.g. US-WI => WI
	 *
	 * @param {string|undefined} code
	 * @return {string}
	 * @private
	 */
	_subdivisionCode (code) {
		if (!code)
			return '';

		code = code.toUpperCase();

		return code.indexOf('-') > -1 ? code.slice(code.indexOf('-') + 1) : code;
	}

}
