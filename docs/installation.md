# Installation et déploiement

[← Retour au README](../README.md)

> Ces étapes supposent que le code et les fichiers de configuration ont été créés. Elles n'ont pas encore été testées.

## Prérequis

- Node.js (version LTS) et npm
- Firebase CLI : `npm install -g firebase-tools`
- Java (JDK), nécessaire aux émulateurs Firestore et Storage
- Deux projets Firebase : **développement** et **production**
- [Flutter SDK](https://docs.flutter.dev/get-started/install) (inclut Dart), Android Studio ou le SDK Android, et un appareil ou un émulateur Android

## Configuration Firebase

À faire pour chacun des deux projets.

### Authentification

1. Dans **Authentication > Sign-in method**, activez **Google** (clients), **E-mail/Mot de passe** (administrateurs) et **Anonyme** (jetons de notification des visiteurs).
2. Ajoutez les domaines du site dans **Authentication > Settings > Authorized domains** (`localhost` seulement pour le projet de développement).
3. Créez le compte administrateur, puis ajoutez dans Firestore le document `admins/{UID}` avec `active: true`.

### Paramètres de la boutique

Créez `settings/store` avec `whatsappNumber` et `currency`.

### Variables du site

Copiez `storefront-web/.env.example` vers `storefront-web/.env.local` :

```
VITE_FIREBASE_API_KEY=
VITE_FIREBASE_AUTH_DOMAIN=
VITE_FIREBASE_PROJECT_ID=
VITE_FIREBASE_STORAGE_BUCKET=
VITE_FIREBASE_MESSAGING_SENDER_ID=
VITE_FIREBASE_APP_ID=
VITE_FIREBASE_VAPID_KEY=
VITE_WHATSAPP_NUMBER=[VOTRE NUMÉRO]
```

- `settings/store` est la **référence** pour le numéro WhatsApp. `VITE_WHATSAPP_NUMBER` sert seulement de secours s'il ne peut pas être lu.
- Format international, sans `+` ni espaces. Vérifiez le numéro avant la mise en ligne.
- Prévoyez une configuration distincte pour la production, et vérifiez le projet visé avant de construire le site.

### App Check

Enregistrez l'application Web dans **App Check**, configurez le fournisseur et un jeton de débogage pour le développement. Voir [Sécurité](securite.md).

### Notifications web

1. Dans Cloud Messaging, créez une clé Web Push (VAPID) et renseignez `VITE_FIREBASE_VAPID_KEY`.
2. En production, le site doit être servi en HTTPS.
3. Ne demandez l'autorisation qu'après une action du client.
4. La prise en charge dépend du navigateur. Sur iPhone et iPad, le site doit notamment être ajouté à l'écran d'accueil. La boutique doit rester pleinement utilisable sans notifications.

### Facturation

Les **Cloud Functions**, les tâches planifiées et **Firebase Storage** demandent le forfait **Blaze** (paiement à l'usage, moyen de paiement requis). Vérifiez la tarification actuelle et configurez des **alertes de budget**. Une alerte ne plafonne pas la dépense.

## Lancement local

### Boutique web

```powershell
cd storefront-web
npm install
npm run dev
```

La boutique est accessible sur **http://localhost:5173**. Le port 8080 reste libre pour l'émulateur Firestore.

### Cloud Functions

```powershell
cd functions
npm install
npm run build
```

### Émulateurs

```powershell
firebase emulators:start
```

L'application doit être configurée pour utiliser les émulateurs en développement.

## Déploiement

Associez d'abord les alias `dev` et `prod` aux deux projets :

```powershell
firebase use --add
```

Validez sur `dev`, exécutez les [tests](exploitation.md), puis déployez en production.

Règles et index :

```powershell
firebase deploy --only firestore,storage --project prod
```

Cloud Functions :

```powershell
firebase deploy --only functions --project prod
```

Site, après construction avec la configuration de production :

```powershell
npm --prefix storefront-web run build
```

```powershell
firebase deploy --only hosting --project prod
```

## Application mobile (Android)

Elle est placée dans `mobile/` et utilise les mêmes Cloud Functions que le web. Enregistrez l'application Android dans chacun des deux projets Firebase et gardez les configurations de développement et de production séparées.

```powershell
cd mobile
flutter pub get
flutter run -d <ID_DE_VOTRE_APPAREIL>
```

- Configurez Cloud Messaging et App Check pour Android.
- Enregistrez les empreintes SHA-1 et SHA-256 de chaque clé de signature dans Firebase (développement, publication et, le cas échéant, signature par Google Play), puis récupérez `google-services.json`. La connexion Google en dépend.
- Une pression sur une notification ouvre la fiche produit dans l'application.
- Le panier local utilisera `shared_preferences`.
- Android 13 et ultérieur demande l'autorisation pour les notifications.
- Pour les premiers tests, un APK peut être partagé directement. La publication sur le Play Store demande un compte développeur et une validation.
