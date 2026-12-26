/* Saymon Sez — спонзори: Авто школа Флорида (позиции 1 и 2, горе), Кафе Маестро (позиција 3, лево), Ацко КВ (позиција 5, десно). */
add_action( 'template_redirect', function () {
	if ( is_admin() || is_feed() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
		return;
	}
	ob_start( 'ssz_sponsor_logos_replace' );
}, 1 );

if ( ! function_exists( 'ssz_sponsor_logos_replace' ) ) {
	function ssz_sponsor_logos_replace( $html ) {
		if ( ! is_string( $html ) || false === strpos( $html, 'ssz-sponsor-card' ) ) {
			return $html;
		}
		$sponsors = array(
			1 => array(
				'name'  => 'Авто школа Флорида',
				'url'   => 'https://www.facebook.com/profile.php?id=100064478480509',
				'img'   => 'https://saymonsez.mk/wp-content/uploads/2026/12/avto-skola-florida-poster.jpg',
				'video' => 'https://saymonsez.mk/wp-content/uploads/2026/12/avto-skola-florida.mp4',
				'alt'   => 'Авто школа Флорида, телефон 071 444 794',
				'bg'    => '#000000',
				'class' => 'ssz-ad-wide',
			),
			2 => array(
				'name'  => 'Авто школа Флорида',
				'url'   => 'https://www.facebook.com/profile.php?id=100064478480509',
				'img'   => 'https://saymonsez.mk/wp-content/uploads/2026/12/avto-skola-florida-baner.jpg',
				'alt'   => 'Авто школа Флорида, телефон 071 444 794',
				'bg'    => '#fdfdfd',
				'class' => 'ssz-ad-wide',
			),
			3 => array(
				'name' => 'Кафе Маестро',
				'url'  => 'https://www.instagram.com/maestro.kafe',
				'img'  => 'https://saymonsez.mk/wp-content/uploads/2026/12/sponzor-kafe-maestro.jpg',
				'alt'  => 'Кафе Маестро, since 1997',
				'bg'   => '#ffffff',
			),
			5 => array(
				'name' => 'Ацко КВ Тетово',
				'url'  => 'https://www.facebook.com/AckoK.V',
				'img'  => 'https://saymonsez.mk/wp-content/uploads/2026/12/sponzor-acko-kv-tetovo-poster.jpg',
				'video' => 'https://saymonsez.mk/wp-content/uploads/2026/12/sponzor-acko-kv-tetovo.mp4',
				'alt'  => 'Ацко КВ Тетово, 072 246 661 и 078 246 661',
				'bg'   => '#000000',
			),
		);
		foreach ( $sponsors as $n => $s ) {
			$cls    = isset( $s['class'] ) ? $s['class'] : 'ssz-ad-square';
			$target = ( 0 === strpos( $s['url'], 'tel:' ) ) ? '' : ' target="_blank"';
			$figure = '<figure class="ssz-sponsor-card ' . $cls . '"><figcaption>' . ( 1 === $n ? 'Главен спонзор' : 'Спонзор' ) . '</figcaption>'
				. '<a class="ssz-ad-art" href="' . esc_url( $s['url'], array( 'http', 'https', 'tel' ) ) . '"' . $target . ' rel="sponsored noopener" aria-label="' . esc_attr( $s['name'] ) . '" style="background:' . esc_attr( $s['bg'] ) . '">'
				. ( ! empty( $s['video'] )
					? '<video src="' . esc_url( $s['video'] ) . '" poster="' . esc_url( $s['img'] ) . '" autoplay muted loop playsinline preload="metadata" aria-label="' . esc_attr( $s['alt'] ) . '" style="display:block;width:100%;height:100%;object-fit:contain"></video>'
					: '<img src="' . esc_url( $s['img'] ) . '" alt="' . esc_attr( $s['alt'] ) . '" loading="lazy" decoding="async" width="300" height="300">' )
				. '</a></figure>';
			$html = preg_replace(
				'#<figure class="ssz-sponsor-card ' . $cls . '"><figcaption>Спонзор · Демо ' . $n . '</figcaption>.*?</figure>#su',
				$figure,
				$html,
				1
			);
		}
		return $html;
	}
}
