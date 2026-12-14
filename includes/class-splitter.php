<?php
/**
 * Depth-aware top-level HTML splitter and box placement.
 *
 * @package Megop_Inline_Related_Content
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Finds safe insertion points between top-level elements of rendered
 * content and picks the reading-friendly ones.
 *
 * Existing bytes are never modified; boxes are only inserted at boundaries
 * where the element depth is zero. Malformed markup degrades to "fewer
 * boxes", never to corrupted output.
 */
final class Megop_IRC_Splitter {

	/**
	 * Elements that never have a closing tag.
	 */
	const VOID_TAGS = 'area,base,br,col,embed,hr,img,input,link,meta,param,source,track,wbr';

	/**
	 * Raw-text elements: their content is skipped verbatim.
	 */
	const RAW_TAGS = 'script,style,textarea,title';

	/**
	 * Block-level elements that implicitly close an open <p>.
	 */
	const P_CLOSERS = 'address,article,aside,blockquote,details,div,dl,fieldset,figcaption,figure,footer,form,h1,h2,h3,h4,h5,h6,header,hr,main,nav,ol,p,pre,section,table,ul';

	/**
	 * No box directly after these (what follows belongs to them).
	 */
	const NO_AFTER = 'h1,h2,h3,h4,h5,h6,figure,img,picture,video,audio,iframe,hr,br,script,style,noscript,aside,nav,form,details,summary,figcaption,#comment';

	/**
	 * No box directly before these (the previous paragraph introduces them).
	 */
	const NO_BEFORE = 'ul,ol,dl,table,pre,blockquote,figure,img,picture,video,audio,iframe,form,li,dt,dd,hr,br,aside,nav,script,style,noscript,code,details,figcaption,#comment';

	/**
	 * Preferred: a box right before a section heading.
	 */
	const HEADINGS = 'h2,h3,h4';

	/**
	 * Split HTML into top-level segments.
	 *
	 * @param string $html Rendered content.
	 * @return array[] Each: start, end, tag, class, words.
	 */
	public static function segments( $html ) {
		$html     = (string) $html;
		$len      = strlen( $html );
		$void     = array_flip( explode( ',', self::VOID_TAGS ) );
		$raw      = array_flip( explode( ',', self::RAW_TAGS ) );
		$pclosers = array_flip( explode( ',', self::P_CLOSERS ) );
		$segments = array();
		$cur      = null;
		$stack    = array();
		$pos      = 0;
		$re       = '/<!--.*?-->|<!\[CDATA\[.*?\]\]>|<![^>]*>|<(\/?)([a-zA-Z][a-zA-Z0-9\-]*)((?:"[^"]*"|\'[^\']*\'|[^"\'>])*)>/s';

		while ( $pos < $len && preg_match( $re, $html, $m, PREG_OFFSET_CAPTURE, $pos ) ) {
			$tag_start = (int) $m[0][1];
			$tag_end   = $tag_start + strlen( $m[0][0] );

			// Top-level text that is not inside any element.
			if ( null === $cur && $tag_start > $pos ) {
				$text = substr( $html, $pos, $tag_start - $pos );
				if ( '' !== trim( $text ) ) {
					$segments[] = self::make_segment( $html, $pos, $tag_start, '#text', '' );
				}
			}

			$is_comment = ( ! isset( $m[2] ) || -1 === (int) $m[2][1] );
			if ( $is_comment ) {
				if ( null === $cur ) {
					$segments[] = self::make_segment( $html, $tag_start, $tag_end, '#comment', '' );
				}
				$pos = $tag_end;
				continue;
			}

			$closing = ( '/' === $m[1][0] );
			$name    = strtolower( $m[2][0] );
			$attrs   = (string) $m[3][0];

			if ( ! $closing ) {
				$self_closing = isset( $void[ $name ] ) || '/' === substr( rtrim( $attrs ), -1 );

				if ( null === $cur ) {
					$cur = array(
						'start' => $tag_start,
						'tag'   => $name,
						'class' => self::attr( $attrs, 'class' ),
					);
					$stack = array();
					if ( $self_closing ) {
						$segments[] = self::make_segment( $html, $tag_start, $tag_end, $name, $cur['class'] );
						$cur        = null;
						$pos        = $tag_end;
						continue;
					}
					$stack[] = $name;
				} elseif ( ! $self_closing ) {
					// An open <p> is implicitly closed by a block-level start tag.
					if ( 'p' === end( $stack ) && isset( $pclosers[ $name ] ) ) {
						array_pop( $stack );
						if ( empty( $stack ) ) {
							$segments[] = self::make_segment( $html, $cur['start'], $tag_start, $cur['tag'], $cur['class'] );
							$cur        = array(
								'start' => $tag_start,
								'tag'   => $name,
								'class' => self::attr( $attrs, 'class' ),
							);
						}
					}
					$stack[] = $name;
				}

				if ( isset( $raw[ $name ] ) && ! $self_closing ) {
					$close = stripos( $html, '</' . $name, $tag_end );
					if ( false === $close ) {
						$pos = $len;
						break;
					}
					$gt  = strpos( $html, '>', $close );
					$pos = ( false === $gt ) ? $len : $gt + 1;
					array_pop( $stack );
					if ( empty( $stack ) ) {
						$segments[] = self::make_segment( $html, $cur['start'], $pos, $cur['tag'], $cur['class'] );
						$cur        = null;
					}
					continue;
				}

				$pos = $tag_end;
				continue;
			}

			// Closing tag.
			if ( null === $cur ) {
				$pos = $tag_end; // Stray close at top level: ignore.
				continue;
			}
			$found = false;
			for ( $k = count( $stack ) - 1; $k >= 0; $k-- ) {
				if ( $stack[ $k ] === $name ) {
					$stack = array_slice( $stack, 0, $k );
					$found = true;
					break;
				}
			}
			if ( $found && empty( $stack ) ) {
				$segments[] = self::make_segment( $html, $cur['start'], $tag_end, $cur['tag'], $cur['class'] );
				$cur        = null;
			}
			$pos = $tag_end;
		}

		if ( null !== $cur ) {
			// Unclosed element: it swallows the rest. No boundary after it.
			$segments[] = self::make_segment( $html, $cur['start'], $len, $cur['tag'], $cur['class'] );
		} elseif ( $pos < $len && '' !== trim( substr( $html, $pos ) ) ) {
			$segments[] = self::make_segment( $html, $pos, $len, '#text', '' );
		}

		return $segments;
	}

	/**
	 * Build one segment record.
	 *
	 * @param string $html  Full HTML.
	 * @param int    $start Start offset.
	 * @param int    $end   End offset (exclusive).
	 * @param string $tag   Tag name.
	 * @param string $class Class attribute.
	 * @return array
	 */
	private static function make_segment( $html, $start, $end, $tag, $class ) {
		$words = 0;
		if ( '#comment' !== $tag && 'script' !== $tag && 'style' !== $tag ) {
			$words = Megop_IRC_Text::word_count( substr( $html, $start, $end - $start ) );
		}
		return array(
			'start' => $start,
			'end'   => $end,
			'tag'   => $tag,
			'class' => $class,
			'words' => $words,
		);
	}

	/**
	 * Read one attribute from a raw attribute string.
	 *
	 * @param string $attrs Attribute string.
	 * @param string $name  Attribute name.
	 * @return string
	 */
	private static function attr( $attrs, $name ) {
		if ( '' === $attrs || false === stripos( $attrs, $name ) ) {
			return '';
		}
		if ( preg_match( '/(?:^|\s)' . preg_quote( $name, '/' ) . '\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+))/i', $attrs, $m ) ) {
			foreach ( array( 1, 2, 3 ) as $i ) {
				if ( isset( $m[ $i ] ) && '' !== $m[ $i ] ) {
					return $m[ $i ];
				}
			}
		}
		return '';
	}

	/**
	 * Total reading words across segments.
	 *
	 * @param array $segments Segments.
	 * @return int
	 */
	public static function total_words( array $segments ) {
		$n = 0;
		foreach ( $segments as $s ) {
			$n += (int) $s['words'];
		}
		return $n;
	}

	/**
	 * Candidate insertion points: boundary after segment i.
	 *
	 * @param array $segments      Segments.
	 * @param array $after_classes Class prefixes that forbid a box after them.
	 * @return array[] Each: i, cum (words before the boundary), heading (bool), label.
	 */
	public static function points( array $segments, array $after_classes = array() ) {
		$no_after  = array_flip( explode( ',', self::NO_AFTER ) );
		$no_before = array_flip( explode( ',', self::NO_BEFORE ) );
		$headings  = array_flip( explode( ',', self::HEADINGS ) );
		$points    = array();
		$cum       = 0;
		$n         = count( $segments );

		for ( $i = 0; $i < $n - 1; $i++ ) {
			$cum += (int) $segments[ $i ]['words'];
			$a = $segments[ $i ];
			$b = $segments[ $i + 1 ];

			if ( isset( $no_after[ $a['tag'] ] ) || isset( $no_before[ $b['tag'] ] ) ) {
				continue;
			}
			if ( 0 === (int) $a['words'] ) {
				continue; // Spacer, wrapper or media-only paragraph.
			}
			if ( '' !== $a['class'] && self::class_matches( $a['class'], $after_classes ) ) {
				continue;
			}
			if ( '' !== $b['class'] && self::class_matches( $b['class'], $after_classes ) ) {
				continue;
			}
			$points[] = array(
				'i'       => $i,
				'cum'     => $cum,
				'heading' => isset( $headings[ $b['tag'] ] ),
				'after'   => $a['tag'],
				'before'  => $b['tag'],
			);
		}
		return $points;
	}

	/**
	 * Does a class attribute start with one of the prefixes?
	 *
	 * @param string $class    Class attribute value.
	 * @param array  $prefixes Prefixes.
	 * @return bool
	 */
	private static function class_matches( $class, array $prefixes ) {
		if ( empty( $prefixes ) ) {
			return false;
		}
		foreach ( preg_split( '/\s+/', trim( $class ) ) as $c ) {
			foreach ( $prefixes as $p ) {
				if ( '' !== $p && 0 === strpos( $c, $p ) ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * Choose boundaries for N boxes.
	 *
	 * @param array $points Candidate points from points().
	 * @param int   $total  Total words.
	 * @param array $opts   boxes, min_before, min_between, min_after, prefer_heading, snap_window.
	 * @return array[] Chosen points in document order.
	 */
	public static function place( array $points, $total, array $opts ) {
		$boxes = max( 0, (int) $opts['boxes'] );
		if ( 0 === $boxes || empty( $points ) || $total <= 0 ) {
			return array();
		}
		$min_before  = (int) $opts['min_before'];
		$min_between = max( 1, (int) $opts['min_between'] );
		$min_after   = (int) $opts['min_after'];
		$prefer      = ! empty( $opts['prefer_heading'] );
		$snap        = max( 0, (int) $opts['snap_window'] );

		$chosen = array();
		$last   = 0;
		$used   = array();

		for ( $k = 1; $k <= $boxes; $k++ ) {
			$ideal = (int) round( $total * $k / ( $boxes + 1 ) );
			$best  = null;
			$bestd = PHP_INT_MAX;
			$besth = null;
			$hd    = PHP_INT_MAX;

			foreach ( $points as $idx => $p ) {
				if ( isset( $used[ $idx ] ) ) {
					continue;
				}
				$c = (int) $p['cum'];
				if ( $c < $min_before || ( $total - $c ) < $min_after ) {
					continue;
				}
				if ( $c - $last < $min_between && $last > 0 ) {
					continue;
				}
				if ( 0 === $last && $c < $min_before ) {
					continue;
				}
				$d = abs( $c - $ideal );
				if ( $d < $bestd ) {
					$bestd = $d;
					$best  = $idx;
				}
				if ( $prefer && ! empty( $p['heading'] ) && $d <= $snap && $d < $hd ) {
					$hd    = $d;
					$besth = $idx;
				}
			}

			$pick = ( null !== $besth ) ? $besth : $best;
			if ( null === $pick ) {
				continue;
			}
			// Keep document order: a later ideal must not land before an earlier pick.
			if ( (int) $points[ $pick ]['cum'] <= $last && $last > 0 ) {
				continue;
			}
			$used[ $pick ] = true;
			$chosen[]      = $points[ $pick ];
			$last          = (int) $points[ $pick ]['cum'];
		}

		usort( $chosen, function ( $a, $b ) {
			return $a['i'] - $b['i'];
		} );
		return $chosen;
	}

	/**
	 * Insert boxes at chosen points.
	 *
	 * @param string $html     Original HTML.
	 * @param array  $segments Segments.
	 * @param array  $chosen   Chosen points (document order).
	 * @param array  $boxes    Box HTML strings, one per chosen point.
	 * @param string $end_box  Optional box appended at the very end.
	 * @return string
	 */
	public static function insert( $html, array $segments, array $chosen, array $boxes, $end_box = '' ) {
		$out = (string) $html;
		for ( $k = count( $chosen ) - 1; $k >= 0; $k-- ) {
			if ( empty( $boxes[ $k ] ) ) {
				continue;
			}
			$i   = (int) $chosen[ $k ]['i'];
			$off = (int) $segments[ $i ]['end'];
			$out = substr( $out, 0, $off ) . "\n" . $boxes[ $k ] . "\n" . substr( $out, $off );
		}
		if ( '' !== $end_box ) {
			$out .= "\n" . $end_box . "\n";
		}
		return $out;
	}

	/**
	 * Human-readable description of a point (for the test tool).
	 *
	 * @param array $point    Point.
	 * @param array $segments Segments.
	 * @param string $html    HTML.
	 * @return string
	 */
	public static function describe( array $point, array $segments, $html ) {
		$i    = (int) $point['i'];
		$next = isset( $segments[ $i + 1 ] ) ? $segments[ $i + 1 ] : null;
		$text = '';
		if ( $next ) {
			$text = Megop_IRC_Text::plain( substr( $html, $next['start'], $next['end'] - $next['start'] ) );
			$text = mb_substr( $text, 0, 60, 'UTF-8' );
		}
		return sprintf( '<%1$s> #%2$d | %3$d words | next <%4$s>: %5$s', $point['after'], $i + 1, (int) $point['cum'], $point['before'], $text );
	}
}
