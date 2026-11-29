import { GLTFLoader } from 'three/addons/loaders/GLTFLoader.js';
import { DRACOLoader } from 'three/addons/loaders/DRACOLoader.js';
export function createGLTFLoader() {
  const draco = new DRACOLoader();
  // Resolve relative to the public entry, not the lazy chunk.
  draco.setDecoderPath(new URL('../draco/', import.meta.url).href);
  const loader = new GLTFLoader();
  loader.setDRACOLoader(draco);
  return { loader, dispose: () => draco.dispose() };
}
