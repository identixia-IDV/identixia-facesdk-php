# Identixia FaceSDK for PHP

```bash
composer require identixia/facesdk-native:2.0.3
```

```php
$sdk = FaceSdk::load("/path/to/libidentixia_face.so");
```

## Models, license, and grant

This package does not contain models. Download the edition you licensed:

```
https://downloads.identixia.com/facesdk/2.0.3/models/
```

Ship `catalog.ixm`, the model files, `license.txt`, and `grant.json` with the app or server.
A license key is required to open the models.
