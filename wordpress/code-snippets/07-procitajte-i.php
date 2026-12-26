/* Saymon Sez — „Прочитајте и“: 4 вести од истата рубрика на крајот на секоја вест (само внатрешни линкови). */
add_filter( 'the_content', function ( $content ) {
	if ( ! is_singular( 'post' ) || ! in_the_loop() || ! is_main_query() ) {
		return $content;
	}
	$post_id = get_the_ID();
	$key     = 'ssz_related_' . $post_id;
	$html    = get_transient( $key );
	if ( false === $html ) {
		$cats = wp_get_post_categories( $post_id );
		$args = array(
			'post_type'           => 'post',
			'post_status'         => 'publish',
			'posts_per_page'      => 4,
			'post__not_in'        => array( $post_id ),
			'ignore_sticky_posts' => true,
			'no_found_rows'       => true,
		);
		if ( $cats ) {
			$args['category__in'] = $cats;
		}
		$q = new WP_Query( $args );
		if ( $q->post_count < 4 ) {
			unset( $args['category__in'] );
			$args['post__not_in'] = array_merge( array( $post_id ), wp_list_pluck( $q->posts, 'ID' ) );
			$args['posts_per_page'] = 4 - $q->post_count;
			$q->posts = array_merge( $q->posts, get_posts( $args ) );
		}
		$items = '';
		foreach ( $q->posts as $p ) {
			$thumb  = get_the_post_thumbnail( $p, 'medium', array( 'loading' => 'lazy', 'alt' => '' ) );
			$items .= '<li><a href="' . esc_url( get_permalink( $p ) ) . '">'
				. ( $thumb ? '<span class="ssz-rel-img">' . $thumb . '</span>' : '' )
				. '<span class="ssz-rel-date">' . esc_html( get_the_date( 'd.m.Y', $p ) ) . '</span>'
				. '<span class="ssz-rel-title">' . esc_html( wp_strip_all_tags( get_the_title( $p ) ) ) . '</span></a></li>';
		}
		$html = $items ? '<style>'
			. '.ssz-related{margin:44px 0 10px;padding-top:26px;border-top:1px solid #ffffff22}'
			. '.ssz-related h2{font-size:20px;margin:0 0 18px;color:#f5f5f0}'
			. '.ssz-related h2:before{content:"";display:inline-block;width:10px;height:10px;background:#ef3340;margin-right:10px;vertical-align:1px}'
			. '.ssz-related ul{list-style:none;margin:0;padding:0;display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:18px}'
			. '.ssz-related li{margin:0}'
			. '.ssz-related a{display:flex;flex-direction:column;gap:8px;height:100%;background:#191b1e;border:1px solid #303336;padding:0 0 14px;color:#f5f5f0;text-decoration:none;transition:border-color .2s}'
			. '.ssz-related a:hover,.ssz-related a:focus{border-color:#ef3340}'
			. '.ssz-rel-img{display:block;aspect-ratio:16/9;overflow:hidden;background:#24272b}'
			. '.ssz-rel-img img{width:100%;height:100%;object-fit:cover;display:block;margin:0}'
			. '.ssz-rel-date{font-size:11px;color:#ff4051;letter-spacing:1px;padding:4px 14px 0}'
			. '.ssz-rel-title{font-size:15px;line-height:1.4;font-weight:700;padding:0 14px}'
			. '@media(max-width:600px){.ssz-related ul{grid-template-columns:1fr}}'
			. '</style><section class="ssz-related" aria-label="Прочитајте и"><h2>Прочитајте и</h2><ul>' . $items . '</ul></section>' : '';
		set_transient( $key, $html, 30 * MINUTE_IN_SECONDS );
	}
	return $content . $html;
}, 20 );
