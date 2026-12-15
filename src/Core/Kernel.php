<?php // phpcs:ignore

namespace SEOPress\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use SEOPress\Core\Container\ContainerSeopress;
use SEOPress\Core\Hooks\ActivationHook;
use SEOPress\Core\Hooks\DeactivationHook;
use SEOPress\Core\Hooks\ExecuteHooks;
use SEOPress\Core\Hooks\ExecuteHooksBackend;
use SEOPress\Core\Hooks\ExecuteHooksFrontend;
use SEOPress\Core\Hooks\ExecuteHooksRestApi;

/**
 * Kernel
 */
abstract class Kernel {
	/**
	 * The container.
	 *
	 * @var ContainerSeopress
	 */
	protected static $container = null;

	/**
	 * The data.
	 *
	 * @var array
	 */
	protected static $data = array(
		'slug'      => null,
		'main_file' => null,
		'file'      => null,
		'root'      => null,
	);

	/**
	 * Interface of each action class, from the release map: `backend`,
	 * `frontend` or `rest`. A class missing here is checked once loaded.
	 *
	 * @var array<string, string>
	 */
	protected static $action_kinds = array();

	/**
	 * ExecuteHooksRestApi classes waiting for rest_api_init, with their instance
	 * once built.
	 *
	 * @var array<string, ExecuteHooksRestApi|null>
	 */
	protected static $rest_api_actions = array();

	/**
	 * The set container function.
	 *
	 * @param ManageContainer $container The container.
	 *
	 * @return void
	 */
	public static function setContainer( ManageContainer $container ) { // phpcs:ignore -- TODO: check if method is outside this class before renaming.
		self::$container = self::getDefaultContainer();
	}

	/**
	 * The get default container function.
	 *
	 * @return ContainerSeopress
	 */
	protected static function getDefaultContainer() { // phpcs:ignore -- TODO: check if method is outside this class before renaming.
		return new ContainerSeopress();
	}

	public static function getContainer() { // phpcs:ignore -- TODO: check if method is outside this class before renaming.
		if ( null === self::$container ) {
			self::$container = self::getDefaultContainer();
		}

		return self::$container;
	}

	/**
	 * Register the hooks of the ExecuteHooksRestApi classes, on rest_api_init.
	 *
	 * Runs first on each rest_api_init: the rest_api_init callbacks those
	 * hooks() add then run in the same pass. Each class is built once, and
	 * calling hooks() again on the same instance adds nothing new, so a second
	 * REST server in one request, or a test restoring the hooks, still ends
	 * with one registration of each callback.
	 *
	 * @since 10.5.0
	 *
	 * @return void
	 */
	public static function hook_rest_api_actions() {
		foreach ( self::$rest_api_actions as $class => $instance ) {
			try {
				if ( null === $instance ) {
					if ( ! class_exists( $class ) ) {
						unset( self::$rest_api_actions[ $class ] );
						continue;
					}
					$instance                         = new $class();
					self::$rest_api_actions[ $class ] = $instance;
				}

				$instance->hooks();
			} catch ( \Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
				// Same as on plugins_loaded: one broken class must not stop the others.
			}
		}
	}

	/**
	 * The handle hooks plugin function.
	 *
	 * @return void
	 */
	public static function handleHooksPlugin() { // phpcs:ignore -- TODO: check if method is outside this class before renaming.
		switch ( current_filter() ) {
			case 'plugins_loaded':
				foreach ( self::getContainer()->getActions() as $key => $class ) {
					try {
						// A release map knows the interface of each class, so a
						// class this request skips is not even loaded.
						$kind = self::$action_kinds[ $class ] ?? null;
						if ( ( 'backend' === $kind && ! is_admin() ) || ( 'frontend' === $kind && is_admin() ) ) {
							continue;
						}
						if ( 'rest' === $kind ) {
							self::$rest_api_actions[ $class ] = null;
							continue;
						}

						if ( ! class_exists( $class ) ) {
							continue;
						}

						// Check the interface before construction: constructors may
						// resolve services that this request will never use.
						switch ( true ) {
							case is_a( $class, ExecuteHooksBackend::class, true ):
								if ( is_admin() ) {
									( new $class() )->hooks();
								}
								break;

							case is_a( $class, ExecuteHooksFrontend::class, true ):
								if ( ! is_admin() ) {
									( new $class() )->hooks();
								}
								break;

							case is_a( $class, ExecuteHooksRestApi::class, true ):
								self::$rest_api_actions[ $class ] = null;
								break;

							case is_a( $class, ExecuteHooks::class, true ):
								( new $class() )->hooks();
								break;
						}
					} catch ( \Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
						// Skip any class that cannot be loaded or instantiated.
						// class_exists() autoloads the file, so a class whose
						// parent interface/class is momentarily unavailable (an
						// in-progress plugin update swapping files, a stale
						// opcache, a partial deploy) throws \Error, not
						// \Exception. Catching \Throwable keeps one broken class
						// from white-screening the whole site during that window.
					}
				}

				if ( ! empty( self::$rest_api_actions ) ) {
					add_action( 'rest_api_init', array( __CLASS__, 'hook_rest_api_actions' ), PHP_INT_MIN );
				}
				break;
			case 'activate_' . self::$data['slug'] . '/' . self::$data['main_file'] . '.php':
				foreach ( self::getContainer()->getActions() as $key => $class ) {
					try {
						if ( ! class_exists( $class ) ) {
							continue;
						}
						$class = new $class();

						if ( $class instanceof ActivationHook ) {
							$class->activate();
						}
					} catch ( \Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
						// Skip any class that cannot be loaded or instantiated.
						// class_exists() autoloads the file, so a class whose
						// parent interface/class is momentarily unavailable (an
						// in-progress plugin update swapping files, a stale
						// opcache, a partial deploy) throws \Error, not
						// \Exception. Catching \Throwable keeps one broken class
						// from white-screening the whole site during that window.
					}
				}
				break;
			case 'deactivate_' . self::$data['slug'] . '/' . self::$data['main_file'] . '.php':
				foreach ( self::getContainer()->getActions() as $key => $class ) {
					try {
						if ( ! class_exists( $class ) ) {
							continue;
						}
						$class = new $class();
						if ( $class instanceof DeactivationHook ) {
							$class->deactivate();
						}
					} catch ( \Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
						// Skip any class that cannot be loaded or instantiated.
						// class_exists() autoloads the file, so a class whose
						// parent interface/class is momentarily unavailable (an
						// in-progress plugin update swapping files, a stale
						// opcache, a partial deploy) throws \Error, not
						// \Exception. Catching \Throwable keeps one broken class
						// from white-screening the whole site during that window.
					}
				}
				break;
		}
	}

	/**
	 * The build container function.
	 *
	 * @return void
	 */
	public static function buildContainer() { // phpcs:ignore -- TODO: check if method is outside this class before renaming.
		$map = self::get_release_container_map();
		if ( null !== $map ) {
			self::getContainer()->set_service_definitions( $map['services'] );
		} else {
			self::buildClasses( self::$data['root'] . '/src/Services', 'services', 'Services\\' );
		}

		// These integrations include procedural hook registration at file load.
		// A release map lists them so each request skips the directory scan:
		// registering each one still loads its file, in the same order.
		if ( null !== $map && isset( $map['thirds'] ) ) {
			foreach ( $map['thirds'] as $third ) {
				try {
					self::getContainer()->setService( $third );
				} catch ( \Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
					// One integration that cannot load must not stop the others.
				}
			}
		} else {
			self::buildClasses( self::$data['root'] . '/src/Thirds', 'services', 'Thirds\\' );
		}

		if ( null !== $map ) {
			foreach ( $map['actions'] as $action ) {
				self::getContainer()->setAction( $action );
			}
			self::$action_kinds = $map['kinds'] ?? array();
		} else {
			self::buildClasses( self::$data['root'] . '/src/Actions', 'actions', 'Actions\\' );
		}
	}

	/**
	 * Use a matching release map, or discover classes normally in a checkout.
	 *
	 * @return array|null
	 */
	private static function get_release_container_map() {
		$file = self::$data['root'] . '/src/Core/container-map.php';
		if ( ! is_file( $file ) ) {
			return null;
		}
		try {
			$map = require $file;
			if ( ! is_array( $map ) || 1 !== ( $map['format'] ?? null ) ||
				! defined( 'SEOPRESS_VERSION' ) || SEOPRESS_VERSION !== ( $map['version'] ?? null ) ||
				empty( $map['services'] ) || empty( $map['actions'] ) || ! is_array( $map['services'] ) || ! is_array( $map['actions'] ) ) {
				return null;
			}
			// Optional: maps generated before the integrations were listed keep the scan.
			$thirds = array();
			if ( isset( $map['thirds'] ) ) {
				if ( ! is_array( $map['thirds'] ) ) {
					return null;
				}
				$thirds = array_values( $map['thirds'] );
			}
			foreach ( array_merge( array_values( $map['services'] ), array_values( $map['actions'] ), $thirds ) as $class ) {
				if ( ! is_string( $class ) || '' === $class ) {
					return null;
				}
			}
			// Optional too: without it, each action class is loaded to check its interface.
			if ( isset( $map['kinds'] ) ) {
				if ( ! is_array( $map['kinds'] ) ) {
					return null;
				}
				foreach ( $map['kinds'] as $class => $kind ) {
					if ( ! isset( $map['actions'][ $class ] ) || ! in_array( $kind, array( 'backend', 'frontend', 'rest' ), true ) ) {
						return null;
					}
				}
			}
			return $map;
		} catch ( \Throwable $error ) {
			// A stale or partially written release must retain directory discovery.
			return null;
		}
	}

	/**
	 * The build classes function.
	 *
	 * @static
	 *
	 * @param string $path The path.
	 * @param string $type The type.
	 * @param string $namespace The namespace.
	 *
	 * @return void
	 */
	public static function buildClasses( $path, $type, $namespace = '' ) { // phpcs:ignore -- TODO: check if method is outside this class before renaming.
		try {
			$files = array_diff( scandir( $path ), array( '..', '.' ) );
			foreach ( $files as $filename ) {
				$path_check = $path . '/' . $filename;

				if ( is_dir( $path_check ) ) {
					self::buildClasses( $path_check, $type, $namespace . $filename . '\\' );
					continue;
				}

				$pathinfo = pathinfo( $filename );
				if ( isset( $pathinfo['extension'] ) && 'php' !== $pathinfo['extension'] ) {
					continue;
				}

				$data = '\\SEOPress\\' . $namespace . str_replace( '.php', '', $filename );

				switch ( $type ) {
					case 'services':
						self::getContainer()->setService( $data );
						break;
					case 'actions':
						self::getContainer()->setAction( $data );
						break;
				}
			}
		} catch ( \Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
			// Keep building the container even if one file cannot be scanned
			// or read (mid-update file swap, permissions): a single bad entry
			// must not abort registration of every other class.
		}
	}

	/**
	 * The execute function.
	 *
	 * @param array $data The data.
	 *
	 * @return void
	 */
	public static function execute( $data ) {
		self::$data = array_merge( self::$data, $data );

		self::buildContainer();

		add_action( 'plugins_loaded', array( __CLASS__, 'handleHooksPlugin' ) );
		register_activation_hook( $data['file'], array( __CLASS__, 'handleHooksPlugin' ) );
		register_deactivation_hook( $data['file'], array( __CLASS__, 'handleHooksPlugin' ) );
	}
}
