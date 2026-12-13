<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Response;

/**
 * Derrière le proxy de Cloudflare, la connexion vient d'un serveur Cloudflare : l'adresse du visiteur est dans « CF-Connecting-IP ».
 * Cet en-tête n'est lu que si la connexion vient bien de Cloudflare, sinon n'importe qui pourrait se donner une autre adresse
 * et contourner les limites de débit.
 */
class IpVisiteurCloudflare
{
    /** Adresses publiées par Cloudflare : https://www.cloudflare.com/ips */
    private const RESEAUX = [
        '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18',
        '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17',
        '162.158.0.0/15', '104.16.0.0/13', '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
        '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32', '2405:8100::/32',
        '2a06:98c0::/29', '2c0f:f248::/32',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $visiteur = $request->headers->get('CF-Connecting-IP');
        $connexion = (string) $request->server->get('REMOTE_ADDR');

        if (filter_var($visiteur, FILTER_VALIDATE_IP) !== false && IpUtils::checkIp($connexion, self::RESEAUX)) {
            $request->server->set('REMOTE_ADDR', $visiteur);
        }

        return $next($request);
    }
}
