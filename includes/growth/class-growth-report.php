<?php
/**
 * Report builder: every Growth Hub screen returns this JSON shape so one small
 * JS renderer can draw all dashboards (KPIs, checks, tables, bars, forms, notes).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class God_Seo_Growth_Report {

	/**
	 * Report payload.
	 *
	 * @var array
	 */
	private $data;

	/**
	 * Constructor.
	 *
	 * @param string $title Report title.
	 * @param string $intro Short description.
	 */
	public function __construct( $title, $intro = '' ) {
		$this->data = array(
			'title'     => $title,
			'intro'     => $intro,
			'score'     => null,
			'kpis'      => array(),
			'sections'  => array(),
			'generated' => time(),
		);
	}

	/**
	 * Build a single check row.
	 *
	 * @param string $status   pass|warn|fail|info.
	 * @param string $title    Check title.
	 * @param string $message  Finding.
	 * @param string $fix      Recommendation.
	 * @param array  $extra    priority (very_high|high|medium|low), tags (array), action (array), link (array), value.
	 * @return array
	 */
	public static function check( $status, $title, $message, $fix = '', $extra = array() ) {
		return array_merge(
			array(
				'status'   => in_array( $status, array( 'pass', 'warn', 'fail', 'info' ), true ) ? $status : 'info',
				'title'    => (string) $title,
				'message'  => (string) $message,
				'fix'      => (string) $fix,
				'priority' => 'medium',
				'tags'     => array(),
			),
			$extra
		);
	}

	/**
	 * Add a KPI tile.
	 *
	 * @param string $label Label.
	 * @param mixed  $value Value.
	 * @param string $tone  good|warn|bad|neutral|brand.
	 * @param string $hint  Optional hint.
	 * @return $this
	 */
	public function kpi( $label, $value, $tone = 'neutral', $hint = '' ) {
		$this->data['kpis'][] = array(
			'label' => (string) $label,
			'value' => is_numeric( $value ) ? self::num( $value ) : (string) $value,
			'tone'  => $tone,
			'hint'  => (string) $hint,
		);
		return $this;
	}

	/**
	 * Add a list of checks.
	 *
	 * @param string $title Section title.
	 * @param array  $items Items from self::check().
	 * @param string $desc  Optional description.
	 * @return $this
	 */
	public function checks( $title, $items, $desc = '' ) {
		$this->data['sections'][] = array(
			'type'  => 'checks',
			'title' => $title,
			'desc'  => $desc,
			'items' => array_values( $items ),
		);
		return $this;
	}

	/**
	 * Add a data table.
	 *
	 * @param string $title   Title.
	 * @param array  $columns key => label.
	 * @param array  $rows    Rows (assoc arrays). Values may be scalars or {text,url} / {text,tone}.
	 * @param string $empty   Empty-state message.
	 * @param string $desc    Description.
	 * @param array  $row_actions Optional row actions: [{label, action, arg_key, confirm}].
	 * @param string $id Optional section anchor for direct navigation.
	 * @return $this
	 */
	public function table( $title, $columns, $rows, $empty = '', $desc = '', $row_actions = array(), $id = '' ) {
		$this->data['sections'][] = array(
			'type'        => 'table',
			'title'       => $title,
			'desc'        => $desc,
			'columns'     => $columns,
			'rows'        => array_values( $rows ),
			'empty'       => $empty ? $empty : 'داده‌ای برای نمایش وجود ندارد.',
			'row_actions' => $row_actions,
			'id'          => sanitize_key( $id ),
		);
		return $this;
	}

	/**
	 * Add horizontal bars (distribution / trend).
	 *
	 * @param string $title Title.
	 * @param array  $items [{label, value, tone}].
	 * @param string $unit  Value unit.
	 * @param string $desc  Description.
	 * @return $this
	 */
	public function bars( $title, $items, $unit = '', $desc = '' ) {
		$this->data['sections'][] = array(
			'type'  => 'bars',
			'title' => $title,
			'desc'  => $desc,
			'unit'  => $unit,
			'items' => array_values( $items ),
		);
		return $this;
	}

	/**
	 * Add an input form that posts to a Growth action.
	 *
	 * @param string $title  Title.
	 * @param string $action Action name.
	 * @param array  $fields [{name,label,type,options,placeholder,value,help}].
	 * @param string $submit Submit label.
	 * @param string $desc   Description.
	 * @param array  $opts   ai (bool) → shows AI badge; confirm (string).
	 * @return $this
	 */
	public function form( $title, $action, $fields, $submit, $desc = '', $opts = array() ) {
		$this->data['sections'][] = array_merge(
			array(
				'type'   => 'form',
				'title'  => $title,
				'desc'   => $desc,
				'action' => $action,
				'fields' => $fields,
				'submit' => $submit,
			),
			$opts
		);
		return $this;
	}

	/**
	 * Add a note / callout. Text is plain (escaped by JS); lines become bullets when $list.
	 *
	 * @param string       $title Title.
	 * @param string|array $text  Text or list of lines.
	 * @param string       $tone  info|good|warn|bad.
	 * @return $this
	 */
	public function note( $title, $text, $tone = 'info' ) {
		$this->data['sections'][] = array(
			'type'  => 'note',
			'title' => $title,
			'text'  => $text,
			'tone'  => $tone,
		);
		return $this;
	}

	/**
	 * Add action buttons row.
	 *
	 * @param array $buttons [{label, action, args, confirm, primary}].
	 * @return $this
	 */
	public function actions( $buttons ) {
		$this->data['sections'][] = array(
			'type'    => 'actions',
			'buttons' => $buttons,
		);
		return $this;
	}

	/**
	 * Add a code / text output block (AI results, generated snippets).
	 *
	 * @param string $title Title.
	 * @param string $text  Content.
	 * @return $this
	 */
	public function output( $title, $text ) {
		$this->data['sections'][] = array(
			'type'  => 'output',
			'title' => $title,
			'text'  => (string) $text,
		);
		return $this;
	}

	/**
	 * Set score explicitly.
	 *
	 * @param int $score 0-100.
	 * @return $this
	 */
	public function set_score( $score ) {
		$this->data['score'] = max( 0, min( 100, (int) round( $score ) ) );
		return $this;
	}

	/**
	 * Compute score from all check sections (priority-weighted).
	 *
	 * @return $this
	 */
	public function score_from_checks() {
		$items = array();
		foreach ( $this->data['sections'] as $sec ) {
			if ( 'checks' === $sec['type'] ) {
				$items = array_merge( $items, $sec['items'] );
			}
		}
		$this->data['score'] = self::score_items( $items );
		return $this;
	}

	/**
	 * Priority-weighted score for a list of checks.
	 *
	 * @param array $items Checks.
	 * @return int|null
	 */
	public static function score_items( $items ) {
		$weights = array(
			'very_high' => 4,
			'high'      => 3,
			'medium'    => 2,
			'low'       => 1,
		);
		$total   = 0;
		$earned  = 0;
		foreach ( $items as $it ) {
			if ( 'info' === $it['status'] ) {
				continue;
			}
			$w      = isset( $weights[ $it['priority'] ] ) ? $weights[ $it['priority'] ] : 2;
			$total += $w;
			if ( 'pass' === $it['status'] ) {
				$earned += $w;
			} elseif ( 'warn' === $it['status'] ) {
				$earned += $w * 0.5;
			}
		}
		return $total > 0 ? (int) round( ( $earned / $total ) * 100 ) : null;
	}

	/**
	 * Return the raw array.
	 *
	 * @return array
	 */
	public function to_array() {
		return $this->data;
	}

	/**
	 * Format numbers compactly.
	 *
	 * @param mixed $n Number.
	 * @return string
	 */
	public static function num( $n ) {
		if ( ! is_numeric( $n ) ) {
			return (string) $n;
		}
		$f = (float) $n;
		if ( floor( $f ) === $f ) {
			return number_format( $f );
		}
		return number_format( $f, abs( $f ) < 1 ? 3 : 1 );
	}

	/**
	 * Linked cell helper.
	 *
	 * @param string $text Text.
	 * @param string $url  URL.
	 * @return array
	 */
	public static function link( $text, $url ) {
		return array(
			'text' => (string) $text,
			'url'  => (string) $url,
		);
	}

	/**
	 * Toned cell helper (badges).
	 *
	 * @param string $text Text.
	 * @param string $tone good|warn|bad|neutral.
	 * @return array
	 */
	public static function badge( $text, $tone = 'neutral' ) {
		return array(
			'text' => (string) $text,
			'tone' => $tone,
		);
	}
}
