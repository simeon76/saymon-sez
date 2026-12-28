/* Saymon Sez — дополнување на структурираните податоци на производите (Google Merchant listings):
 * brand, validFrom, shippingDetails со цена на достава од поставките на WooCommerce
 * и hasMerchantReturnPolicy (14 дена; персонализираните без враќање) кога страницата за враќање е објавена. */

if ( ! function_exists( 'ssz_schema_flat_rate' ) ) {
	/** Цената на „Курирска достава“ (flat_rate) за зоната Македонија, од поставките на WooCommerce. */
	function ssz_schema_flat_rate() {
		if ( ! class_exists( 'WC_Shipping_Zones' ) ) {
			return null;
		}
		foreach ( WC_Shipping_Zones::get_zones() as $zone ) {
			$codes = wp_list_pluck( $zone['zone_locations'], 'code' );
			if ( ! in_array( 'MK', $codes, true ) ) {
				continue;
			}
			foreach ( $zone['shipping_methods'] as $m ) {
				if ( 'flat_rate' === $m->id && 'yes' === $m->enabled ) {
					$cost = $m->get_option( 'cost' );
					if ( is_numeric( $cost ) ) {
						return (float) $cost;
					}
				}
			}
		}
		return null;
	}
}

add_filter( 'woocommerce_structured_data_product', function ( $markup, $product ) {
	if ( ! is_array( $markup ) || ! $product instanceof WC_Product ) {
		return $markup;
	}
	if ( empty( $markup['brand'] ) ) {
		$markup['brand'] = array( '@type' => 'Brand', 'name' => 'Saymon Sez' );
	}
	if ( isset( $markup['sku'] ) ) {
		$markup['sku'] = (string) $markup['sku'];
	}
	if ( empty( $markup['offers'] ) || ! is_array( $markup['offers'] ) ) {
		return $markup;
	}
	$currency = get_woocommerce_currency();
	$rate     = ssz_schema_flat_rate();
	$created  = $product->get_date_created();
	$sale_on  = $product->get_date_on_sale_from();
	$valid    = $sale_on ? $sale_on : $created;

	$return_policy = null;
	$refund_page   = (int) get_option( 'woocommerce_refund_returns_page_id' );
	// Политика на сопственикот (28.12.2026): 14 дена, доставата при враќање ја плаќа купувачот,
	// персонализираните производи не се враќаат.
	if ( $refund_page && 'publish' === get_post_status( $refund_page ) ) {
		$personal = (bool) preg_match( '/персонализиран/ui', $product->get_name() );
		$return_policy = $personal ? array(
			'@type'                => 'MerchantReturnPolicy',
			'applicableCountry'    => 'MK',
			'returnPolicyCategory' => 'https://schema.org/MerchantReturnNotPermitted',
			'merchantReturnLink'   => get_permalink( $refund_page ),
		) : array(
			'@type'                => 'MerchantReturnPolicy',
			'applicableCountry'    => 'MK',
			'returnPolicyCategory' => 'https://schema.org/MerchantReturnFiniteReturnWindow',
			'merchantReturnDays'   => 14,
			'returnMethod'         => 'https://schema.org/ReturnByMail',
			'returnFees'           => 'https://schema.org/ReturnShippingFees',
			'merchantReturnLink'   => get_permalink( $refund_page ),
		);
	}

	foreach ( $markup['offers'] as $i => $offer ) {
		if ( ! is_array( $offer ) ) {
			continue;
		}
		if ( $valid && empty( $offer['validFrom'] ) ) {
			$markup['offers'][ $i ]['validFrom'] = $valid->date( 'c' );
		}
		if ( null !== $rate ) {
			$markup['offers'][ $i ]['shippingDetails'] = array(
				'@type'               => 'OfferShippingDetails',
				'shippingRate'        => array( '@type' => 'MonetaryAmount', 'value' => $rate, 'currency' => $currency ),
				'shippingDestination' => array( '@type' => 'DefinedRegion', 'addressCountry' => 'MK' ),
			);
		}
		if ( $return_policy ) {
			$markup['offers'][ $i ]['hasMerchantReturnPolicy'] = $return_policy;
		}
	}
	return $markup;
}, 20, 2 );
