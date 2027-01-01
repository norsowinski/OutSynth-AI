(module
 (func (export "integer") (param $n i32) (result i32)
 (local $x i32)
 (loop $again
 local.get $x i32.const 1664525 i32.mul i32.const 1013904223 i32.add local.set $x
 local.get $n i32.const 1 i32.sub local.tee $n br_if $again)
 local.get $x)
 (func (export "float") (param $n i32) (result f64)
 (local $x f64)
 (loop $again
 local.get $x f64.const 0.99 f64.mul f64.const 1 f64.add local.set $x
 local.get $n i32.const 1 i32.sub local.tee $n br_if $again)
 local.get $x)
 (func (export "simd") (param $n i32) (result i32)
 (local $x v128)
 (loop $again
 local.get $x v128.const i32x4 1 2 3 4 i32x4.add local.set $x
 local.get $n i32.const 1 i32.sub local.tee $n br_if $again)
 local.get $x i32x4.extract_lane 3)
)
