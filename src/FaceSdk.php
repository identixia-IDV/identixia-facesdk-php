<?php
final class FaceSdk {
    private FFI $ffi;

    private function __construct(FFI $ffi) { $this->ffi = $ffi; }

    public static function load(string $library): self {
        self::pin($library);
        $ffi = FFI::cdef("
            typedef struct { const uint8_t *ptr; size_t len; } ix_face_bytes;
            typedef struct { ix_face_bytes name; ix_face_bytes data; } ix_face_part;
            typedef struct {
                uint32_t struct_size;
                ix_face_bytes json;
                const ix_face_part *parts;
                size_t part_count;
            } ix_face_request;
            typedef struct ix_face_ctx ix_face_ctx;
            typedef struct ix_face_result ix_face_result;
            uint32_t ix_face_abi_version(void);
            int32_t ix_face_create(const ix_face_request *config, ix_face_ctx **ctx, ix_face_result **out);
            int32_t ix_face_execute(ix_face_ctx *ctx, const ix_face_request *req, ix_face_result **out);
            ix_face_bytes ix_face_result_json(const ix_face_result *out);
            void ix_face_result_release(ix_face_result *out);
            void ix_face_destroy(ix_face_ctx *ctx);
            int ix_face_activate(const char *license);
        ", $library);
        if (($ffi->ix_face_abi_version() >> 16) !== 1) {
            throw new RuntimeException("ABI major is not 1");
        }
        return new self($ffi);
    }

    /**
     * Keeps the library in the process until it ends. PHP unloads FFI libraries during shutdown, before the SDK's
     * runtime has finished with them, and the process would crash after the script has done its work.
     */
    private static ?FFI $pinned = null;

    private static function pin(string $library): void {
        if (PHP_OS_FAMILY === "Windows") return;
        try {
            $loader = FFI::cdef("void *dlopen(const char *path, int flags);");
        } catch (FFI\Exception $unavailable) {
            $loader = FFI::cdef("void *dlopen(const char *path, int flags);", PHP_OS_FAMILY === "Darwin" ? "/usr/lib/libSystem.B.dylib" : "libdl.so.2");
        }
        $loader->dlopen($library, 0x2 | (PHP_OS_FAMILY === "Darwin" ? 0x80 : 0x1000)); // RTLD_NOW | RTLD_NODELETE
        self::$pinned = $loader;
    }

    public function activate(string $license): void {
        if ($this->ffi->ix_face_activate($license) !== 0) {
            throw new RuntimeException("license was not accepted");
        }
    }

    public function open(string $configJson) {
        [$req, $keep] = $this->request($configJson, []);
        $ctx = $this->ffi->new("ix_face_ctx*");
        $out = $this->ffi->new("ix_face_result*");
        $status = $this->ffi->ix_face_create(FFI::addr($req), FFI::addr($ctx), FFI::addr($out));
        $detail = "";
        if (!FFI::isNull($out)) {
            $blob = $this->ffi->ix_face_result_json($out);
            $reply = json_decode(FFI::string($blob->ptr, $blob->len), true);
            $detail = $reply["error"]["message"] ?? $reply["error"]["code"] ?? "";
            $this->ffi->ix_face_result_release($out);
        }
        if ($status !== 0 || FFI::isNull($ctx)) {
            throw new RuntimeException("open failed (status $status)" . ($detail !== "" ? ": $detail" : ""));
        }
        return $ctx;
    }

    public function execute($ctx, string $requestJson, array $parts = []): array {
        [$req, $keep] = $this->request($requestJson, $parts);
        $out = $this->ffi->new("ix_face_result*");
        $this->ffi->ix_face_execute($ctx, FFI::addr($req), FFI::addr($out));
        if (FFI::isNull($out)) throw new RuntimeException("execute failed");
        $blob = $this->ffi->ix_face_result_json($out);
        $text = FFI::string($blob->ptr, $blob->len);
        $this->ffi->ix_face_result_release($out);
        return json_decode($text, true);
    }

    public function close($ctx): void {
        $this->ffi->ix_face_destroy($ctx);
    }

    private function request(string $json, array $parts): array {
        $keep = [$json];
        $req = $this->ffi->new("ix_face_request");
        $req->struct_size = FFI::sizeof($req);
        $jsonBuf = $this->ffi->new("uint8_t[" . max(1, strlen($json)) . "]");
        FFI::memcpy($jsonBuf, $json, strlen($json));
        $keep[] = $jsonBuf;
        $req->json->ptr = $this->ffi->cast("const uint8_t*", $jsonBuf);
        $req->json->len = strlen($json);
        $req->part_count = count($parts);
        if ($parts) {
            $raw = $this->ffi->new("ix_face_part[" . count($parts) . "]");
            $i = 0;
            foreach ($parts as $name => $data) {
                $nameBuf = $this->ffi->new("uint8_t[" . max(1, strlen($name)) . "]");
                FFI::memcpy($nameBuf, $name, strlen($name));
                $dataBuf = $this->ffi->new("uint8_t[" . max(1, strlen($data)) . "]");
                FFI::memcpy($dataBuf, $data, strlen($data));
                $keep[] = $nameBuf;
                $keep[] = $dataBuf;
                $raw[$i]->name->ptr = $this->ffi->cast("const uint8_t*", $nameBuf);
                $raw[$i]->name->len = strlen($name);
                $raw[$i]->data->ptr = $this->ffi->cast("const uint8_t*", $dataBuf);
                $raw[$i]->data->len = strlen($data);
                $i++;
            }
            $keep[] = $raw;
            $req->parts = $this->ffi->cast("const ix_face_part*", $raw);
        }
        return [$req, $keep];
    }
}
