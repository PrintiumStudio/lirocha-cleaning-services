// Independent versioned module; import only when a feature needs 3D.
import * as THREE from 'three';
import { OrbitControls } from 'three/addons/controls/OrbitControls.js';
import { GLTFLoader } from 'three/addons/loaders/GLTFLoader.js';
import { DRACOLoader } from 'three/addons/loaders/DRACOLoader.js';
export { THREE, OrbitControls, GLTFLoader, DRACOLoader };
export const revision = THREE.REVISION;
export function createRenderer(canvas, options = {}) {
  if (!canvas?.getContext) return null;
  try {
    const context = canvas.getContext('webgl2', { antialias: true, alpha: true });
    if (!context) return null;
    return new THREE.WebGLRenderer({ ...options, canvas, context });
  } catch { return null; }
}
// Decoder files live beside the versioned module, never on a CDN.
export function createGLTFLoader() {
  const draco = new DRACOLoader();
  draco.setDecoderPath(new URL('./draco/', import.meta.url).href);
  const loader = new GLTFLoader();
  loader.setDRACOLoader(draco);
  return { loader, dispose: () => draco.dispose() };
}
