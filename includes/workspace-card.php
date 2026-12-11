<?php
/**
 * Workspace card: a logo, a short "about" line and pinned notes, shown at the
 * top of a workspace with its members. Owners and organizers edit it.
 *
 * The logo is an emoji or a small picture the browser has already shrunk
 * (stored inline as a data URL, never in the Media Library, so it stays
 * private to the workspace and costs a few KB).
 *
 * @package FamilyNotebook
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Biggest stored logo picture, as a data URL (about 45 KB of image). */
const FAMNB_LOGO_MAX_CHARS = 60000;

/** Most notes pinned to a card. */
const FAMNB_MAX_PINNED = 6;

function famnb_card_option( $ws_id ) {
	return 'famnb_ws_card_' . absint( $ws_id );
}

/** The workspace's card: logo, about, pinned (note ids). */
function famnb_workspace_card( $ws_id ) {
	$card = get_option( famnb_card_option( $ws_id ), array() );
	$card = is_array( $card ) ? $card : array();
	return array(
		'logo'   => isset( $card['logo'] ) ? (string) $card['logo'] : '',
		'about'  => isset( $card['about'] ) ? (string) $card['about'] : '',
		'pinned' => isset( $card['pinned'] ) ? array_values( array_map( 'absint', (array) $card['pinned'] ) ) : array(),
	);
}

/**
 * A logo is an emoji (or a few letters) up to 8 characters, or a PNG, JPEG or
 * WebP data URL whose bytes really are that kind of image. SVG is refused
 * because it can carry script. Returns '' for anything else.
 */
function famnb_clean_logo( $logo ) {
	$logo = trim( (string) $logo );
	if ( '' === $logo ) {
		return '';
	}
	if ( 0 === strpos( $logo, 'data:' ) ) {
		if ( strlen( $logo ) > FAMNB_LOGO_MAX_CHARS || ! preg_match( '#^data:image/(png|jpeg|webp);base64,([A-Za-z0-9+/=]+)$#', $logo, $m ) ) {
			return '';
		}
		$bytes = base64_decode( $m[2], true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- checking an uploaded logo picture.
		if ( false === $bytes ) {
			return '';
		}
		$info = function_exists( 'getimagesizefromstring' ) ? @getimagesizefromstring( $bytes ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- bad bytes are expected input.
		$mime = 'image/' . $m[1];
		if ( ! $info || $info['mime'] !== $mime || $info[0] < 1 || $info[0] > 512 || $info[1] < 1 || $info[1] > 512 ) {
			return '';
		}
		return 'data:' . $mime . ';base64,' . base64_encode( $bytes ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- re-encoding the checked picture.
	}
	$logo = sanitize_text_field( $logo );
	return mb_strlen( $logo ) <= 8 ? $logo : mb_substr( $logo, 0, 8 );
}

/** Pinned notes: notes (not folders) of this workspace, in the given order, at most 6. */
function famnb_clean_pinned( $ids, $ws_id ) {
	$out = array();
	foreach ( (array) $ids as $id ) {
		$id   = absint( $id );
		$post = $id ? get_post( $id ) : null;
		if ( ! $post || 'famnb_note_page' !== $post->post_type || 0 === (int) $post->post_parent || in_array( $id, $out, true ) ) {
			continue;
		}
		if ( (int) get_post_meta( $id, '_famnb_workspace_id', true ) !== (int) $ws_id ) {
			continue;
		}
		$out[] = $id;
		if ( count( $out ) >= FAMNB_MAX_PINNED ) {
			break;
		}
	}
	return $out;
}

/** Save a card from raw input. Only the keys present change. */
function famnb_save_workspace_card( $ws_id, $params ) {
	$card = famnb_workspace_card( $ws_id );
	if ( array_key_exists( 'logo', $params ) ) {
		$card['logo'] = famnb_clean_logo( $params['logo'] );
	}
	if ( array_key_exists( 'about', $params ) ) {
		$about         = sanitize_textarea_field( (string) $params['about'] );
		$card['about'] = mb_substr( $about, 0, 200 );
	}
	if ( array_key_exists( 'pinned', $params ) ) {
		$card['pinned'] = famnb_clean_pinned( $params['pinned'], $ws_id );
	}
	update_option( famnb_card_option( $ws_id ), $card, false );
	return $card;
}

/** The card as the app shows it: pinned notes with titles and folders, plus members. */
function famnb_card_for_app( $ws_id ) {
	$card   = famnb_workspace_card( $ws_id );
	$pinned = array();
	foreach ( $card['pinned'] as $id ) {
		$post = get_post( $id );
		// A pinned note that was deleted or moved to another workspace drops off.
		if ( $post && 'famnb_note_page' === $post->post_type && 'trash' !== $post->post_status && (int) get_post_meta( $id, '_famnb_workspace_id', true ) === (int) $ws_id ) {
			$pinned[] = array(
				'id'        => $id,
				'title'     => $post->post_title,
				'parent_id' => (int) $post->post_parent,
			);
		}
	}
	$members = array();
	foreach ( famnb_workspace_member_names( $ws_id ) as $uid => $name ) {
		$members[] = array(
			'id'   => (int) $uid,
			'name' => $name,
		);
	}
	return array(
		'logo'    => $card['logo'],
		'about'   => $card['about'],
		'pinned'  => $pinned,
		'members' => $members,
	);
}

/** GET /workspaces/{id}/card — any member. */
function famnb_api_get_card( $request ) {
	$ws = intval( $request['id'] );
	if ( ! famnb_is_user_authorized_for_workspace( $ws ) ) {
		return famnb_forbidden();
	}
	return rest_ensure_response( famnb_card_for_app( $ws ) );
}

/** PUT /workspaces/{id}/card {logo?, about?, pinned?} — owners and organizers. */
function famnb_api_save_card( $request ) {
	$ws = intval( $request['id'] );
	if ( ! famnb_user_can_manage_workspace( $ws ) ) {
		return famnb_forbidden( __( 'Only owners and organizers can change the workspace card.', 'family-notebook' ) );
	}
	$params = (array) $request->get_json_params();
	if ( isset( $params['logo'] ) && '' !== trim( (string) $params['logo'] ) && '' === famnb_clean_logo( $params['logo'] ) ) {
		return new WP_Error( 'famnb_bad_logo', __( 'That picture could not be used. Try a PNG, JPEG or WebP image.', 'family-notebook' ), array( 'status' => 400 ) );
	}
	famnb_save_workspace_card( $ws, $params );
	return rest_ensure_response( famnb_card_for_app( $ws ) );
}

/** Remove the card when its workspace is deleted. */
function famnb_delete_workspace_card( $ws_id ) {
	delete_option( famnb_card_option( $ws_id ) );
}
