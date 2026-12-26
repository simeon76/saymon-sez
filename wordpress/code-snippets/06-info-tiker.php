/* Saymon Sez — инфо тикер со најновите вести (само внатрешни линкови кон saymonsez.mk). */
add_action( 'template_redirect', function () {
	if ( is_admin() || is_feed() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
		return;
	}
	ob_start( 'ssz_news_ticker_inject' );
}, 2 );

if ( ! function_exists( 'ssz_news_ticker_html' ) ) {
	function ssz_news_ticker_html() {
		$cached = get_transient( 'ssz_news_ticker_html' );
		if ( false !== $cached ) {
			return $cached;
		}
		$posts = get_posts( array(
			'numberposts'      => 10,
			'post_type'        => 'post',
			'post_status'      => 'publish',
			'suppress_filters' => false,
		) );
		if ( ! $posts ) {
			return '';
		}
		$today = wp_date( 'Y-m-d' );
		$items = '';
		foreach ( $posts as $p ) {
			$when   = ( get_the_date( 'Y-m-d', $p ) === $today ) ? get_the_date( 'H:i', $p ) : get_the_date( 'd.m.', $p );
			$items .= '<li><a href="' . esc_url( get_permalink( $p ) ) . '"><time>' . esc_html( $when ) . '</time>'
				. esc_html( wp_strip_all_tags( get_the_title( $p ) ) ) . '</a></li>';
		}
		$css = '<style id="ssz-ticker-css">'
			. '.ssz-ticker{display:flex;align-items:stretch;background:#111316;border-top:1px solid #ffffff14;border-bottom:1px solid #ffffff14;font:600 14px/1.2 Inter,system-ui,sans-serif;color:#f5f5f0;overflow:hidden}'
			. '.ssz-ticker-label{flex:none;display:flex;align-items:center;gap:8px;background:#ef3340;color:#fff;padding:0 16px;font-weight:800;font-size:12px;letter-spacing:1.5px;text-transform:uppercase;text-decoration:none}'
			. '.ssz-ticker-label:before{content:"";width:8px;height:8px;border-radius:50%;background:#fff;animation:ssz-pulse 1.6s infinite}'
			. '.ssz-ticker-viewport{flex:1;overflow:hidden;position:relative;mask-image:linear-gradient(90deg,transparent,#000 24px,#000 calc(100% - 24px),transparent)}'
			. '.ssz-ticker-track{display:flex;width:max-content;animation:ssz-scroll 90s linear infinite}'
			. '.ssz-ticker:hover .ssz-ticker-track,.ssz-ticker:focus-within .ssz-ticker-track{animation-play-state:paused}'
			. '.ssz-ticker ul{display:flex;list-style:none;margin:0;padding:0}'
			. '.ssz-ticker li{flex:none}'
			. '.ssz-ticker li a{display:flex;align-items:center;gap:10px;padding:12px 26px 12px 0;color:#f5f5f0;text-decoration:none;white-space:nowrap}'
			. '.ssz-ticker li a:before{content:"";width:5px;height:5px;background:#ef3340;border-radius:50%;margin-left:26px}'
			. '.ssz-ticker li a:hover,.ssz-ticker li a:focus{color:#ff6b77;text-decoration:underline}'
			. '.ssz-ticker time{color:#ff4051;font-weight:700;font-variant-numeric:tabular-nums}'
			. '@keyframes ssz-scroll{from{transform:translateX(0)}to{transform:translateX(-50%)}}'
			. '@keyframes ssz-pulse{0%,100%{opacity:1}50%{opacity:.25}}'
			. '@media(max-width:600px){.ssz-ticker{font-size:13px}.ssz-ticker-label{padding:0 10px;font-size:10px}.ssz-ticker-track{animation-duration:70s}}'
			. '@media(prefers-reduced-motion:reduce){.ssz-ticker-track{animation:none}.ssz-ticker-viewport{overflow-x:auto}.ssz-ticker-label:before{animation:none}}'
			. '</style>';
		$html = $css
			. '<nav class="ssz-ticker" aria-label="Најнови вести">'
			. '<a class="ssz-ticker-label" href="' . esc_url( home_url( '/news/' ) ) . '">Најново</a>'
			. '<div class="ssz-ticker-viewport"><div class="ssz-ticker-track">'
			. '<ul>' . $items . '</ul><ul aria-hidden="true">' . str_replace( '<a ', '<a tabindex="-1" ', $items ) . '</ul>'
			. '</div></div></nav>';
		set_transient( 'ssz_news_ticker_html', $html, 5 * MINUTE_IN_SECONDS );
		return $html;
	}
}

if ( ! function_exists( 'ssz_news_ticker_inject' ) ) {
	function ssz_news_ticker_inject( $html ) {
		if ( ! is_string( $html ) || false !== strpos( $html, 'class="ssz-ticker"' ) ) {
			return $html;
		}
		$pos = strpos( $html, '</header>' );
		if ( false === $pos || false === strpos( $html, 'class="site-header"' ) ) {
			return $html;
		}
		$ticker = ssz_news_ticker_html();
		if ( '' === $ticker ) {
			return $html;
		}
		return substr_replace( $html, '</header>' . $ticker, $pos, strlen( '</header>' ) );
	}
}

add_action( 'transition_post_status', function ( $new, $old, $post ) {
	if ( 'post' === $post->post_type && ( 'publish' === $new || 'publish' === $old ) ) {
		delete_transient( 'ssz_news_ticker_html' );
	}
}, 10, 3 );
add_action( 'post_updated', function () {
	delete_transient( 'ssz_news_ticker_html' );
} );
