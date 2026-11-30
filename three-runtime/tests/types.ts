import { Scene, PerspectiveCamera, WebGLRenderer } from 'three';
import { OrbitControls } from 'three/addons/controls/OrbitControls.js';
import { GLTFLoader } from 'three/addons/loaders/GLTFLoader.js';
import { DRACOLoader } from 'three/addons/loaders/DRACOLoader.js';
export function typeProbe(renderer: WebGLRenderer, camera: PerspectiveCamera): Scene {
  const controls = new OrbitControls(camera, renderer.domElement);
  controls.dispose();
  const decoder = new DRACOLoader();
  new GLTFLoader().setDRACOLoader(decoder);
  decoder.dispose();
  return new Scene();
}
