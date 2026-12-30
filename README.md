# Identixia FaceSDK for PHP

PHP SDK for face recognition and liveness detection in web services and Laravel integrations.

<!-- identixia-sample-links -->
See the [Identixia Face SDK sample apps](https://github.com/identixia-IDV/identixia-face-samples) for platform examples and [release downloads](https://github.com/identixia-IDV/identixia-face-samples/releases).

```bash
composer require identixia/facesdk-native:2.0.4
```

```php
$sdk = FaceSdk::load("/path/to/libidentixia_face.so");
```

## Models, license, and grant

This package does not contain models. Download the edition you licensed:

```
https://downloads.identixia.com/facesdk/2.0.4/models/
```

Ship `catalog.ixm`, the model files, `license.txt`, and `grant.json` with the app or server.
A license key is required to open the models.
