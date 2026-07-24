<?php
/**
 * dskh_get_system_prompt()
 *
 * Thin wrapper that returns the assembled system prompt
 * from DSKH_Training::build_system_prompt().
 *
 * Developed by Spartan Logic Builders.
 */

defined( 'ABSPATH' ) || exit;

function dskh_get_system_prompt(): string {
    return DSKH_Training::build_system_prompt();
}
