<?php
/**
 * The base configuration for WordPress
 *
 * The wp-config.php creation script uses this file during the installation.
 * You don't have to use the web site, you can copy this file to "wp-config.php"
 * and fill in the values.
 *
 * This file contains the following configurations:
 *
 * * Database settings
 * * Secret keys
 * * Database table prefix
 * * Localized language
 * * ABSPATH
 *
 * @link https://wordpress.org/support/article/editing-wp-config-php/
 *
 * @package WordPress
 */

// ** Database settings - You can get this info from your web host ** //
/** The name of the database for WordPress */
define( 'DB_NAME', 'local' );

/** Database username */
define( 'DB_USER', 'root' );

/** Database password */
define( 'DB_PASSWORD', 'root' );

/** Database hostname */
define( 'DB_HOST', 'localhost' );

/** Database charset to use in creating database tables. */
define( 'DB_CHARSET', 'utf8' );

/** The database collate type. Don't change this if in doubt. */
define( 'DB_COLLATE', '' );

/**#@+
 * Authentication unique keys and salts.
 *
 * Change these to different unique phrases! You can generate these using
 * the {@link https://api.wordpress.org/secret-key/1.1/salt/ WordPress.org secret-key service}.
 *
 * You can change these at any point in time to invalidate all existing cookies.
 * This will force all users to have to log in again.
 *
 * @since 2.6.0
 */
define( 'AUTH_KEY',          '[C@[BJ-C9/.UCUeyuYdDY?]u2 SqFq:]wKQzIC~hYHoG_Z_S@5KG3F*.=6 JAf!S' );
define( 'SECURE_AUTH_KEY',   'Rre7a(H5QZp$$|2z^p?0<{@>{$wFO|//NF[cfK>7+D3-2 eK7V.@e{/:n$R{N(XW' );
define( 'LOGGED_IN_KEY',     'XT~;OlJlp@xAP 9siSTjEQB0`MV=2m<YekY<fTX[7ii#MG6G^+@4p:&I,5lTrD;5' );
define( 'NONCE_KEY',         '2aE=@iT2Knq~vmI] 4CGJO./]5jw1[DsL@Av._9$L%J*v^!>ocds*5!B_KMI<L4t' );
define( 'AUTH_SALT',         '~-xEqWs2%]zffO,XnvO$}Q&Y->v:.%ra$DBW(ae5_YGxv&rPa6o,XW[t#g9~Y|qF' );
define( 'SECURE_AUTH_SALT',  'mnIwd|FNN(w@_aF@D6525[g;z1+5o+aL$V,^4w~<A]/A8!^RL*@$xkWhd{.P0CDV' );
define( 'LOGGED_IN_SALT',    '^>jl{Gsy(Zg<PKV2Fnk<s(kd[uQ]Qt4ER&gGU pQR{PW,7Q3y,Mpxe3:%s>CSU!p' );
define( 'NONCE_SALT',        'I2R+|dxt7k,XSWS%T;!X.ga4=e4>];uYioas95kE`(SChALNPFIXro!8#zNzIQl/' );
define( 'WP_CACHE_KEY_SALT', ':[urofv5 .H*^P!Te@=77~l)W-Jdq2svth !~/ZSI^/^iPGjKuslMJ3!)?x,/v/v' );


/**#@-*/

/**
 * WordPress database table prefix.
 *
 * You can have multiple installations in one database if you give each
 * a unique prefix. Only numbers, letters, and underscores please!
 */
$table_prefix = 'wp_';


/* Add any custom values between this line and the "stop editing" line. */



/**
 * For developers: WordPress debugging mode.
 *
 * Change this to true to enable the display of notices during development.
 * It is strongly recommended that plugin and theme developers use WP_DEBUG
 * in their development environments.
 *
 * For information on other constants that can be used for debugging,
 * visit the documentation.
 *
 * @link https://wordpress.org/support/article/debugging-in-wordpress/
 */
if ( ! defined( 'WP_DEBUG' ) ) {
	define( 'WP_DEBUG', false );
}

define( 'WP_ENVIRONMENT_TYPE', 'local' );
/* That's all, stop editing! Happy publishing. */

/** Absolute path to the WordPress directory. */
if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}

/** Sets up WordPress vars and included files. */
require_once ABSPATH . 'wp-settings.php';
