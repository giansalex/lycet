<?php

final class PostInstall
{
    public static function run()
    {
        if (!getenv('LYCET_BETA')) {
            return;
        }

        self::copyCertLogo();
    }

    private static function copyCertLogo()
    {
        $logoPath = __DIR__.'/../tests/Resources/logo.jpg';
        $certPath = __DIR__.'/../tests/Resources/SFSCert.pem';

        echo 'Copiar certificado, logo para pruebas.'.PHP_EOL;
        copy($logoPath, __DIR__.'/../data/logo.jpg');
        copy($certPath, __DIR__.'/../data/cert.pem');
    }
}

PostInstall::run();