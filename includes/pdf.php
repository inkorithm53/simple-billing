<?php
/**
 * Minimal dependency-free PDF writer (A4, Helvetica, JPEG images).
 */
defined( 'ABSPATH' ) || exit;

class SB_PDF {

	const W = 595.28;
	const H = 841.89;

	public $y = 40;
	private $c = '';
	private $pages = array();
	private $imgs = array();
	private static $wr = null;
	private static $wb = null;

	private static function widths( $bold ) {
		if ( null === self::$wr ) {
			$d = array_fill( 0, 10, 556 );
			self::$wr = array_merge(
				array( 278, 278, 355, 556, 556, 889, 667, 191, 333, 333, 389, 584, 278, 333, 278, 278 ),
				$d,
				array( 278, 278, 584, 584, 584, 556, 1015 ),
				array( 667, 667, 722, 722, 667, 611, 778, 722, 278, 500, 667, 556, 833, 722, 778, 667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611 ),
				array( 278, 278, 278, 469, 556, 333 ),
				array( 556, 556, 500, 556, 556, 278, 556, 556, 222, 222, 500, 222, 833, 556, 556, 556, 556, 333, 500, 278, 556, 500, 722, 500, 500, 500 ),
				array( 334, 260, 334, 584 )
			);
			self::$wb = array_merge(
				array( 278, 333, 474, 556, 556, 889, 722, 238, 333, 333, 389, 584, 278, 333, 278, 278 ),
				$d,
				array( 333, 333, 584, 584, 584, 611, 975 ),
				array( 722, 722, 722, 722, 667, 611, 778, 722, 278, 556, 722, 611, 833, 722, 778, 667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611 ),
				array( 333, 278, 333, 584, 556, 333 ),
				array( 556, 611, 556, 611, 556, 333, 611, 611, 278, 278, 556, 278, 889, 611, 611, 611, 611, 389, 556, 333, 611, 556, 778, 556, 556, 500 ),
				array( 389, 280, 389, 584 )
			);
		}
		return $bold ? self::$wb : self::$wr;
	}

	/** UTF-8 to Windows-1252 (the PDF base font encoding). */
	public static function enc( $s ) {
		$s = str_replace( array( "\r", '₹' ), array( '', 'Rs.' ), (string) $s );
		if ( function_exists( 'iconv' ) ) {
			$r = @iconv( 'UTF-8', 'CP1252//TRANSLIT//IGNORE', $s );
			if ( false !== $r ) {
				return $r;
			}
		}
		if ( function_exists( 'mb_convert_encoding' ) ) {
			return mb_convert_encoding( $s, 'Windows-1252', 'UTF-8' );
		}
		return preg_replace( '/[^\x20-\x7E\n]/', '?', $s );
	}

	/** Width in points of an already-encoded string. */
	public function width( $s, $size, $bold = false ) {
		$w = self::widths( $bold );
		$t = 0;
		for ( $i = 0, $n = strlen( $s ); $i < $n; $i++ ) {
			$o  = ord( $s[ $i ] ) - 32;
			$t += ( $o >= 0 && $o < 95 ) ? $w[ $o ] : 556;
		}
		return $t * $size / 1000;
	}

	private function w( $s, $size, $bold ) {
		return $this->width( self::enc( $s ), $size, $bold );
	}

	/** Word-wrap UTF-8 text into lines that fit $max points. */
	public function wrap( $text, $max, $size, $bold = false ) {
		$out  = array();
		$text = str_replace( array( "\r\n", "\r" ), "\n", (string) $text );
		foreach ( explode( "\n", $text ) as $para ) {
			$line = '';
			foreach ( preg_split( '/\s+/', trim( $para ), -1, PREG_SPLIT_NO_EMPTY ) as $word ) {
				while ( $this->w( $word, $size, $bold ) > $max ) {
					$chars = preg_split( '//u', $word, -1, PREG_SPLIT_NO_EMPTY );
					if ( ! $chars || count( $chars ) < 2 ) {
						break;
					}
					if ( '' !== $line ) {
						$out[] = $line;
						$line  = '';
					}
					$part = '';
					$k    = 0;
					foreach ( $chars as $ch ) {
						if ( '' !== $part && $this->w( $part . $ch, $size, $bold ) > $max ) {
							break;
						}
						$part .= $ch;
						$k++;
					}
					$out[] = $part;
					$word  = implode( '', array_slice( $chars, $k ) );
					if ( '' === $word ) {
						break;
					}
				}
				if ( '' === $word ) {
					continue;
				}
				$try = '' === $line ? $word : $line . ' ' . $word;
				if ( '' !== $line && $this->w( $try, $size, $bold ) > $max ) {
					$out[] = $line;
					$line  = $word;
				} else {
					$line = $try;
				}
			}
			$out[] = $line;
		}
		return $out ? $out : array( '' );
	}

	/** Draw one line of text. $y is the baseline measured from the top. */
	public function text( $x, $y, $s, $size = 10, $bold = false, $align = 'L', $gray = 0 ) {
		$s = preg_replace( '/[\x00-\x1F\x7F]/', ' ', self::enc( $s ) );
		$w = $this->width( $s, $size, $bold );
		if ( 'R' === $align ) {
			$x -= $w;
		} elseif ( 'C' === $align ) {
			$x -= $w / 2;
		}
		$s        = str_replace( array( '\\', '(', ')' ), array( '\\\\', '\\(', '\\)' ), $s );
		$this->c .= sprintf( "BT /%s %.2F Tf %.2F g %.2F %.2F Td (%s) Tj ET\n", $bold ? 'F2' : 'F1', $size, $gray, $x, self::H - $y, $s );
	}

	public function line( $x1, $y1, $x2, $y2, $gray = 0.8, $width = 0.6 ) {
		$this->c .= sprintf( "%.2F G %.2F w %.2F %.2F m %.2F %.2F l S\n", $gray, $width, $x1, self::H - $y1, $x2, self::H - $y2 );
	}

	public function rect( $x, $y, $w, $h, $gray ) {
		$this->c .= sprintf( "%.2F g %.2F %.2F %.2F %.2F re f\n", $gray, $x, self::H - $y - $h, $w, $h );
	}

	/** $im = array( 'd' => jpeg bytes, 'w' => px, 'h' => px ). */
	public function img( $im, $x, $y, $w, $h ) {
		$key = md5( $im['d'] );
		if ( ! isset( $this->imgs[ $key ] ) ) {
			$this->imgs[ $key ] = array( 'd' => $im['d'], 'w' => $im['w'], 'h' => $im['h'], 'n' => count( $this->imgs ) + 1 );
		}
		$this->c .= sprintf( "q %.2F 0 0 %.2F %.2F %.2F cm /Im%d Do Q\n", $w, $h, $x, self::H - $y - $h, $this->imgs[ $key ]['n'] );
	}

	/** Start a new page if $h points do not fit. Returns true if it did. */
	public function need( $h ) {
		if ( $this->y + $h > 800 ) {
			$this->new_page();
			return true;
		}
		return false;
	}

	public function new_page() {
		$this->pages[] = $this->c;
		$this->c       = '';
		$this->y       = 40;
	}

	public function output() {
		$pages = array_merge( $this->pages, array( $this->c ) );
		$objs  = array();
		$objs[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
		$objs[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
		$n   = 4;
		$res = '';
		foreach ( $this->imgs as $im ) {
			$n++;
			$objs[ $n ] = '<< /Type /XObject /Subtype /Image /Width ' . (int) $im['w'] . ' /Height ' . (int) $im['h'] . ' /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length ' . strlen( $im['d'] ) . " >>\nstream\n" . $im['d'] . "\nendstream";
			$res       .= '/Im' . $im['n'] . ' ' . $n . ' 0 R ';
		}
		$kids = array();
		foreach ( $pages as $content ) {
			$n++;
			$pid = $n;
			$n++;
			$cid          = $n;
			$objs[ $pid ] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595.28 841.89] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> /XObject << ' . $res . ' >> >> /Contents ' . $cid . ' 0 R >>';
			$objs[ $cid ] = '<< /Length ' . strlen( $content ) . " >>\nstream\n" . $content . "\nendstream";
			$kids[]       = $pid . ' 0 R';
		}
		$objs[1] = '<< /Type /Catalog /Pages 2 0 R >>';
		$objs[2] = '<< /Type /Pages /Kids [' . implode( ' ', $kids ) . '] /Count ' . count( $kids ) . ' >>';
		ksort( $objs );

		$out = "%PDF-1.4\n";
		$off = array();
		foreach ( $objs as $id => $o ) {
			$off[ $id ] = strlen( $out );
			$out       .= $id . " 0 obj\n" . $o . "\nendobj\n";
		}
		$x    = strlen( $out );
		$out .= "xref\n0 " . ( count( $objs ) + 1 ) . "\n0000000000 65535 f \n";
		foreach ( $off as $p ) {
			$out .= sprintf( "%010d 00000 n \n", $p );
		}
		$out .= "trailer\n<< /Size " . ( count( $objs ) + 1 ) . " /Root 1 0 R >>\nstartxref\n" . $x . "\n%%EOF";
		return $out;
	}
}
