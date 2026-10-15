<?php
namespace Sendix\ImageOptimizer;

defined( 'ABSPATH' ) || exit;

/** Original bytes are encrypted in independent authenticated chunks, never publicly readable media. */
final class BackupStore {
    private const CHUNK = 1048576;

    private function key(): string {
        if ( ! function_exists( 'openssl_encrypt' ) ) {
            throw new \RuntimeException( 'OpenSSL est requis pour les sauvegardes.' );
        }
        add_option( 'sio_backup_key', base64_encode( random_bytes( 32 ) ), '', false );
        $key = base64_decode( (string) get_option( 'sio_backup_key' ), true );
        if ( false === $key || strlen( $key ) !== 32 ) {
            throw new \RuntimeException( 'Clé de sauvegarde invalide.' );
        }
        return $key;
    }

    public function create( string $relative, string $digest ): int {
        global $wpdb;
        $path = PathGuard::resolve( $relative );
        $key = $this->key();
        $token = bin2hex( random_bytes( 32 ) );
        $output = PathGuard::resolve( PathGuard::privateRelative(), true ) . '/' . $token . '.sio';
        $in = @fopen( $path, 'rb' );
        $out = @fopen( $output, 'xb' );
        if ( ! is_resource( $in ) || ! is_resource( $out ) ) {
            if ( is_resource( $in ) ) { fclose( $in ); }
            if ( is_resource( $out ) ) { fclose( $out ); @unlink( $output ); }
            throw new \RuntimeException( 'Création de la sauvegarde impossible (droits, disque ou quota).' );
        }
        $complete = false;
        try {
            $this->write( $out, "SIO1\n" );
            $hash = hash_init( 'sha256' );
            $index = 0;
            while ( ! feof( $in ) ) {
                $plain = fread( $in, self::CHUNK );
                if ( false === $plain ) { throw new \RuntimeException( 'Lecture de sauvegarde interrompue.' ); }
                if ( '' === $plain ) { break; }
                hash_update( $hash, $plain );
                $iv = random_bytes( 12 );
                $tag = '';
                $cipher = openssl_encrypt( $plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, $token . ':' . $index++ );
                if ( false === $cipher ) { throw new \RuntimeException( 'Chiffrement impossible.' ); }
                $this->write( $out, pack( 'N', strlen( $cipher ) ) . $iv . $tag . $cipher );
            }
            if ( ! hash_equals( $digest, hash_final( $hash ) ) || ! fflush( $out ) ) {
                throw new \RuntimeException( 'La source a changé ou la sauvegarde est incomplète.' );
            }
            if ( function_exists( 'fsync' ) && ! fsync( $out ) ) {
                throw new \RuntimeException( 'Synchronisation de la sauvegarde impossible.' );
            }
            fclose( $out ); $out = null;
            $row = array( 'token' => $token, 'path' => $relative, 'bytes' => filesize( $path ), 'content_hash' => $digest, 'created_at' => gmdate( 'Y-m-d H:i:s' ) );
            // Read and authenticate the full encrypted backup before committing a replacement.
            $this->read( $row, static function () {} );
            if ( false === $wpdb->insert( Installer::table( 'backups' ), $row ) ) {
                throw new \RuntimeException( 'Enregistrement de la sauvegarde impossible.' );
            }
            $complete = true;
            return (int) $wpdb->insert_id;
        } finally {
            fclose( $in );
            if ( is_resource( $out ) ) { fclose( $out ); }
            if ( ! $complete ) { @unlink( $output ); }
        }
    }

    private function write( $handle, string $data ): void {
        $offset = 0;
        while ( $offset < strlen( $data ) ) {
            $bytes = fwrite( $handle, substr( $data, $offset ) );
            if ( false === $bytes || 0 === $bytes ) {
                throw new \RuntimeException( 'Écriture incomplète : disque plein ou quota atteint.' );
            }
            $offset += $bytes;
        }
    }

    public function read( array $row, callable $consume ): void {
        if ( ! preg_match( '/^[a-f0-9]{64}$/', $row['token'] ) ) {
            throw new \RuntimeException( 'Référence de sauvegarde invalide.' );
        }
        $path = PathGuard::resolve( PathGuard::privateRelative() . '/' . $row['token'] . '.sio', true );
        $in = fopen( $path, 'rb' );
        $hash = hash_init( 'sha256' );
        $index = 0;
        $key = $this->key();
        try {
            if ( "SIO1\n" !== fread( $in, 5 ) ) { throw new \RuntimeException( 'En-tête de sauvegarde invalide.' ); }
            while ( ! feof( $in ) ) {
                $raw = fread( $in, 4 );
                if ( '' === $raw ) { break; }
                if ( strlen( $raw ) !== 4 ) { throw new \RuntimeException( 'Sauvegarde tronquée.' ); }
                $length = unpack( 'N', $raw )[1];
                if ( $length < 1 || $length > self::CHUNK ) { throw new \RuntimeException( 'Bloc de sauvegarde invalide.' ); }
                $iv = fread( $in, 12 ); $tag = fread( $in, 16 ); $cipher = fread( $in, $length );
                if ( strlen( $iv ) !== 12 || strlen( $tag ) !== 16 || strlen( $cipher ) !== $length ) {
                    throw new \RuntimeException( 'Sauvegarde tronquée.' );
                }
                $plain = openssl_decrypt( $cipher, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, $row['token'] . ':' . $index++ );
                if ( false === $plain ) { throw new \RuntimeException( 'Authentification de la sauvegarde impossible.' ); }
                hash_update( $hash, $plain );
                $consume( $plain );
            }
            if ( ! hash_equals( $row['content_hash'], hash_final( $hash ) ) ) {
                throw new \RuntimeException( 'Empreinte de sauvegarde incorrecte.' );
            }
        } finally {
            fclose( $in );
        }
    }
}
