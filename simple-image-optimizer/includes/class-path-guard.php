<?php
namespace Sendix\ImageOptimizer;

defined( 'ABSPATH' ) || exit;

final class PathGuard {
    public static function root(): string {
        $uploads = wp_upload_dir( null, false );
        $root = realpath( $uploads['basedir'] );
        if ( ! empty( $uploads['error'] ) || false === $root ) {
            throw new \RuntimeException( 'Le dossier uploads est inaccessible.' );
        }
        return untrailingslashit( wp_normalize_path( $root ) );
    }

    public static function relative( string $absolute ): string {
        $absolute = wp_normalize_path( $absolute );
        $root = self::root();
        if ( ! str_starts_with( $absolute, $root . '/' ) ) {
            // A configured uploads root may itself be a symlink. Descendant symlinks stay forbidden.
            $base = untrailingslashit( wp_normalize_path( wp_upload_dir( null, false )['basedir'] ) );
            if ( ! str_starts_with( $absolute, $base . '/' ) ) {
                throw new \RuntimeException( 'Chemin extérieur à uploads refusé.' );
            }
            return self::clean( substr( $absolute, strlen( $base ) + 1 ) );
        }
        return self::clean( substr( $absolute, strlen( $root ) + 1 ) );
    }

    public static function clean( string $relative ): string {
        $relative = wp_normalize_path( $relative );
        if ( '' === $relative || str_contains( $relative, "\0" ) || str_contains( $relative, ':' ) ||
            preg_match( '~(^/|(^|/)\.{1,2}(/|$)|//)~', $relative ) ) {
            throw new \RuntimeException( 'Chemin relatif invalide.' );
        }
        return $relative;
    }

    public static function resolve( string $relative, bool $internal = false ): string {
        $relative = self::clean( $relative );
        if ( ! $internal && self::reserved( $relative ) ) {
            throw new \RuntimeException( 'Fichier interne exclu.' );
        }
        $path = self::root();
        foreach ( explode( '/', $relative ) as $part ) {
            $path .= '/' . $part;
            if ( is_link( $path ) ) {
                throw new \RuntimeException( 'Lien symbolique refusé.' );
            }
        }
        $real = realpath( $path );
        if ( false === $real || ! str_starts_with( wp_normalize_path( $real ), self::root() . '/' ) ) {
            throw new \RuntimeException( 'Fichier absent ou extérieur à uploads.' );
        }
        return wp_normalize_path( $real );
    }

    public static function reserved( string $path ): bool {
        return (bool) preg_match( '~(^|/)\.sio[^/]*(/|$)~i', $path );
    }

    public static function privateRelative(): string {
        $token = get_option( 'sio_private_token' );
        if ( ! is_string( $token ) || ! preg_match( '/^[a-f0-9]{32}$/', $token ) ) {
            throw new \RuntimeException( 'Réactivez le plugin pour initialiser son verrou.' );
        }
        return '.sio-private-' . $token;
    }

    public static function initialize(): void {
        $uploads = wp_upload_dir();
        if ( ! empty( $uploads['error'] ) || ! wp_mkdir_p( $uploads['basedir'] ) ) {
            throw new \RuntimeException( 'Impossible de préparer uploads.' );
        }
        add_option( 'sio_private_token', bin2hex( random_bytes( 16 ) ), '', false );
        $dir = self::root() . '/' . self::privateRelative();
        if ( is_link( $dir ) || ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) ) {
            throw new \RuntimeException( 'Impossible de préparer le dossier de verrouillage.' );
        }
        foreach ( array( 'lock' => '', 'index.php' => '<?php http_response_code(404); exit;',
            '.htaccess' => "Require all denied\nDeny from all\n",
            'web.config' => '<configuration><system.webServer><security><authorization><remove users="*" roles="" verbs=""/><add accessType="Deny" users="*"/></authorization></security></system.webServer></configuration>' ) as $file => $content ) {
            if ( ! file_exists( $dir . '/' . $file ) && false === file_put_contents( $dir . '/' . $file, $content, LOCK_EX ) ) {
                throw new \RuntimeException( 'Écriture du verrou impossible. Vérifiez les permissions et le quota.' );
            }
        }
    }
}
