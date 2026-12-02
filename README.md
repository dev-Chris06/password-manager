# Gestionnaire de mots de passe zero-knowledge

Coffre personnel auto-hébergé avec une application web et une extension Chrome. **Le contenu du coffre est chiffré dans le navigateur ou l'extension avant son envoi au serveur.** Le mot de passe maître, la Secret Key et les clés permettant de déchiffrer le coffre restent côté client.

Projet de portfolio développé avec Symfony et TypeScript, actuellement utilisé avec des données fictives de démonstration. Les choix de conception s'inspirent de Bitwarden, de 1Password et des recommandations OWASP.

[Fiche du projet](https://dev-chris06.github.io/projets/password-manager.html) · [Intégration continue](https://github.com/dev-Chris06/password-manager/actions/workflows/ci.yml) · [Guide d'installation](docs/DEVELOPPEMENT.md)

## Périmètre

- **Un seul compte par installation** : les inscriptions se ferment après la création du premier compte. En production, un code d'inscription configuré par le propriétaire protège cette première inscription.
- Interface en français ; extension pour Chrome, Chromium et Edge, à charger en mode développeur.
- Présentation par captures et code source ; aucune instance de démonstration publique n'est déployée.
- L'ancienne version avec chiffrement côté serveur reste consultable sous le tag `avant-refonte`. Elle n'est plus maintenue.

![Le coffre déverrouillé](docs/images/04-coffre.png)

## Utilisation

1. Après installation, créer le compte et conserver le kit de secours contenant la Secret Key.
2. Activer la double authentification avec une application TOTP et conserver les codes de secours.
3. Ajouter des entrées au coffre, utiliser le générateur et retrouver les identifiants par recherche ou catégorie.
4. Exporter une sauvegarde chiffrée depuis les paramètres ; consulter le [guide de restauration](docs/RESTAURATION.md) pour la réimporter.

## Fonctionnalités

- **Chiffrement côté client** : Argon2id, **Secret Key** aléatoire de 128 bits, HKDF et AES-256-GCM ; clé de coffre aléatoire distincte de la clé dérivée.
- **Double authentification TOTP obligatoire**, 10 codes de secours à usage unique ; le coffre chiffré n'est jamais servi avant le second facteur.
- **Coffre sur une seule page** : recherche, catégories, générateur, jauge de robustesse, alerte de réutilisation, tentative d'effacement du presse-papiers après 15 secondes et verrouillage après 5 minutes d'inactivité.
- **Sauvegardes chiffrées autonomes** : déchiffrables sans le serveur d'origine avec le mot de passe maître et la Secret Key valables au moment de l'export ; restauration testée après la perte de la base.
- **Changement du mot de passe maître**, avec renouvellement facultatif de la clé du coffre et de la Secret Key.
- **Mots de passe divulgués** : vérification Have I Been Pwned par k-anonymat (5 caractères d'empreinte envoyés).
- **Extension Chrome** : déchiffrement local et remplissage sur demande, avec contrôle du domaine, du port et de la visibilité du champ. HTTPS est requis hors développement local.
- **Journal de sécurité et limitation des tentatives** : un cookie d'appareil reconnu évite de subir les limites par IP et par email ; l'appareil conserve sa propre limite et le second facteur reste obligatoire.
- **Protection des modifications concurrentes** : contrôle de version atomique en base ; une sauvegarde en conflit reçoit une réponse `409` sans écraser la modification déjà enregistrée.

| Inscription | Kit de secours | Double authentification |
|---|---|---|
| ![Inscription](docs/images/01-inscription.png) | ![Kit de secours](docs/images/02-kit-de-secours.png) | ![Double authentification](docs/images/03-double-authentification.png) |

## Architecture

```mermaid
flowchart LR
  subgraph Client["Navigateur / extension (TypeScript)"]
    UI[Interface] --> C["Module crypto partagé<br/>Argon2id · HKDF · AES-256-GCM"]
  end
  C -->|"preuve d'authentification<br/>blobs chiffrés"| API
  subgraph Serveur["Symfony 7.4 · PHP 8.3+"]
    API[API JSON] --> SEC["Security · RateLimiter<br/>TOTP · CSRF"]
    API --> DB[("MySQL / MariaDB<br/>données chiffrées")]
  end
  UI -.->|"5 caractères d'empreinte SHA-1"| HIBP[Have I Been Pwned]
```

```text
mot de passe maître ─ Argon2id(sel) ─┐
                                     ├─ XOR ─ clé maître ─┬─ HKDF « pm-wrap-v1 » → clé d'enveloppe (non exportable)
Secret Key ───────── HKDF(sel) ──────┘                    └─ HKDF « pm-auth-v1 » → preuve (seule valeur envoyée)

clé du coffre (aléatoire) ─ AES-256-GCM(clé d'enveloppe) → stockée chiffrée sur le serveur
entrée {site, identifiant, mot de passe, notes…} ─ AES-256-GCM(clé du coffre, AAD = UUID) → blob opaque
```

Détails : [plan d'architecture](docs/PLAN.md#4-architecture-cible), [modèle de menace](docs/MENACE.md), [décisions](docs/DECISIONS.md).

## Protection et limites

Le serveur conserve les entrées et la clé du coffre sous forme chiffrée. Il connaît toutefois l'email du compte, les paramètres de dérivation, les métadonnées et les événements du journal. Le secret TOTP est chiffré au repos avec une clé dérivée de `APP_SECRET`, puis déchiffré côté serveur pour vérifier les codes.

| Situation | Résultat |
|---|---|
| Vol de la base de données | Le déchiffrement du coffre nécessite le mot de passe maître et la Secret Key ; l'email et les métadonnées restent lisibles. |
| Vol d'une sauvegarde exportée | Les entrées restent chiffrées ; les paramètres de dérivation, les UUID et la date d'export sont lisibles. |
| Lecture du disque du serveur | `APP_SECRET` peut permettre de déchiffrer le secret TOTP ; il ne permet pas à lui seul de déchiffrer le coffre. |
| Preuve d'authentification interceptée | Elle ne permet pas de dériver les clés du coffre ; l'accès à l'API du coffre exige aussi le second facteur. |
| Serveur servant un JavaScript modifié | L'interface web peut alors capturer les secrets saisis. L'extension utilise son propre code installé localement. |

La Secret Key est mémorisée sur l'appareil (`localStorage` pour le web, `chrome.storage.local` pour l'extension). Un appareil compromis reste donc un risque. La perte du mot de passe maître ou de la Secret Key, sans copie récupérable, empêche l'accès au coffre ; les codes de secours remplacent uniquement le second facteur. L'effacement du presse-papiers dépend des permissions du navigateur.

Le [modèle de menace](docs/MENACE.md) détaille les hypothèses et les limites, notamment les anciennes versions d'entrées qu'un serveur malveillant pourrait renvoyer.

## Pile technique

| Couche | Technologies |
|---|---|
| Serveur | PHP 8.3.36+, 8.4.27+ ou 8.5.12+, Symfony 7.4 LTS, Doctrine, MySQL 8.0 / MariaDB 11.4 |
| Client | TypeScript strict, esbuild, WebCrypto, Argon2id (`hash-wasm`), sans framework UI, compatible Trusted Types |
| Extension | Chrome MV3, service worker, aucun script injecté en permanence |
| Qualité | PHPUnit, PHPStan niveau 8, PHP-CS-Fixer, Vitest, ESLint et Playwright ; CI sur PHP 8.3/8.4/8.5 avec MySQL et PHP 8.3 avec MariaDB |

Les choix sont justifiés dans [docs/DECISIONS.md](docs/DECISIONS.md) (18 décisions).

## Tests

Résultats vérifiés le **2 décembre 2026** dans la [CI du correctif de concurrence](https://github.com/dev-Chris06/password-manager/actions/runs/46863861897) :

| Suite | Contenu |
|---|---|
| PHPUnit (75 tests) | API, isolation entre comptes, limitation, device cookie, double authentification (vecteurs RFC 6238), persistance et conflit entre modifications |
| Vitest (47 tests) | Crypto (vecteurs Argon2id de référence et libsodium, HKDF RFC 5869), Secret Key, générateur, HIBP, règles de domaine de l'extension |
| Playwright (31 tests) | Parcours dans Chromium, extension chargée ; recherche de secrets de démonstration dans le trafic et la base sur un scénario complet ; restauration après perte de la base |

Les 75 tests PHP passent dans chacun des quatre environnements de la CI. Celle-ci applique aussi les migrations, vérifie le schéma et exécute `composer audit` ainsi que `npm audit --omit=dev`. Ces audits ne signalent aucune vulnérabilité connue sur ce passage. Les scénarios de capture d'écran et de vidéo sont activés séparément.

## Démarrer

Prérequis : PHP et ses extensions, Composer 2, MySQL ou MariaDB, Node.js et npm pour compiler le client. La CI utilise Node.js 22. La configuration de `APP_SECRET`, des accès à la base et de PHP est décrite dans le [guide de développement](docs/DEVELOPPEMENT.md).

Après installation des dépendances, configuration et application des migrations selon ce guide :

```bash
npm run build
php -d session.upload_progress.enabled=0 -S 127.0.0.1:8000 -t public
```

Ouvrir ensuite <http://127.0.0.1:8000>. Le serveur PHP intégré sert au développement ; les guides ci-dessous décrivent le déploiement.

- Développement local (sans Docker) : [docs/DEVELOPPEMENT.md](docs/DEVELOPPEMENT.md)
- Déploiement : [mutualisé](docs/deploy/mutualise.md) ou [VPS](docs/deploy/vps.md)
- Extension : [extension/README.md](extension/README.md)
- Restaurer une sauvegarde : [docs/RESTAURATION.md](docs/RESTAURATION.md)

Pour vérifier une installation de développement avec les bases de test configurées :

```bash
composer check
npm run check
npm run test:e2e
```

La commande `npm run test:e2e` recrée la base dédiée à l'environnement `e2e` avant les tests.

## Sécurité

Les contrôles examinés et leurs références de code sont consignés dans la [revue de sécurité du 31 octobre 2026](docs/REVUE_SECURITE.md), qui s'appuie sur des exigences sélectionnées d'OWASP ASVS 4.0.3 niveau 2. Cette revue est datée ; les résultats de maintenance récents figurent dans la CI.

Pour un signalement de sécurité, contacter [christopherahoglele9@gmail.com](mailto:christopherahoglele9@gmail.com). Périmètre et politique : [SECURITY.md](SECURITY.md).

## Maintenance et contributions

Projet développé et maintenu par [Christopher AHO GLELE](https://github.com/dev-Chris06).

Pour une question ou un bug fonctionnel, ouvrir une [issue](https://github.com/dev-Chris06/password-manager/issues) avec la version et les étapes de reproduction, en utilisant des données fictives. Les signalements de sécurité passent par le contact privé indiqué ci-dessus.

Les conventions de code, de commit et de contribution sont décrites dans [CONTRIBUTING.md](CONTRIBUTING.md).

## Licence

[AGPL-3.0-or-later](LICENSE) — © dev-Chris06.
