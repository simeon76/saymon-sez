/* Saymon Sez — тагови под секоја вест (кирилица, па латиница), како внатрешни линкови. */
add_filter( 'the_content', function ( $content ) {
	if ( ! is_singular( 'post' ) || ! in_the_loop() || ! is_main_query() ) {
		return $content;
	}
	$tags = get_the_tags();
	if ( ! $tags || is_wp_error( $tags ) ) {
		return $content;
	}
	usort( $tags, function ( $a, $b ) {
		$ca = (int) preg_match( '/\p{Cyrillic}/u', $a->name );
		$cb = (int) preg_match( '/\p{Cyrillic}/u', $b->name );
		return $ca === $cb ? strcmp( mb_strtolower( $a->name ), mb_strtolower( $b->name ) ) : $cb - $ca;
	} );
	$items = '';
	foreach ( $tags as $t ) {
		$items .= '<li><a href="' . esc_url( get_tag_link( $t ) ) . '" rel="tag">#' . esc_html( $t->name ) . '</a></li>';
	}
	$css = '<style id="ssz-tags-css">'
		. '.ssz-post-tags{margin:30px 0 0;display:flex;flex-wrap:wrap;align-items:center;gap:10px}'
		. '.ssz-post-tags h2{font-size:12px;letter-spacing:1.5px;text-transform:uppercase;color:#a7a9ad;margin:0 6px 0 0}'
		. '.ssz-post-tags ul{list-style:none;margin:0;padding:0;display:flex;flex-wrap:wrap;gap:8px}'
		. '.ssz-post-tags li{margin:0}'
		. '.ssz-post-tags a{display:inline-block;padding:6px 12px;border:1px solid #3a3d41;border-radius:999px;background:#191b1e;color:#e8e8e3;font-size:13px;line-height:1.2;text-decoration:none;transition:border-color .2s,color .2s}'
		. '.ssz-post-tags a:hover,.ssz-post-tags a:focus{border-color:#ef3340;color:#fff}'
		. '</style>';
	return $content . $css . '<nav class="ssz-post-tags" aria-label="Тагови"><h2>Тагови</h2><ul>' . $items . '</ul></nav>';
}, 15 );

/* Поправка: насловната фотографија на вестите да не излегува од екранот на мобилен. */
add_action( 'wp_head', function () {
	echo '<style id="ssz-img-fix">img.wp-post-image{max-width:100%;height:auto}</style>';
}, 99 );
