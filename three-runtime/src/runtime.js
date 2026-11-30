// Explicit WebGL API: no namespace export that retains the entire Three package.
import { REVISION, WebGLRenderer } from 'three';
export {
  Scene, Group, Object3D, Mesh, InstancedMesh, PerspectiveCamera, OrthographicCamera,
  BoxGeometry, PlaneGeometry, CylinderGeometry, SphereGeometry, ConeGeometry,
  RingGeometry, CircleGeometry, BufferGeometry, Float32BufferAttribute, EdgesGeometry,
  ExtrudeGeometry, Shape, MeshStandardMaterial, MeshBasicMaterial, MeshPhongMaterial,
  LineBasicMaterial, LineSegments, AmbientLight, HemisphereLight, DirectionalLight,
  PointLight, Color, Vector2, Vector3, Quaternion, Matrix4, Box3, Raycaster, TextureLoader,
  CanvasTexture, WebGLRenderTarget, MathUtils, DoubleSide, SRGBColorSpace,
  PCFSoftShadowMap, ACESFilmicToneMapping
} from 'three';
export const revision = REVISION;
export function createRenderer(canvas, options = {}) {
  if (!canvas?.getContext) return null;
  try {
    const context = canvas.getContext('webgl2', { antialias: true, alpha: true });
    if (!context) return null;
    return new WebGLRenderer({ ...options, canvas, context });
  } catch { return null; }
}
export async function loadOrbitControls() {
  return (await import('three/addons/controls/OrbitControls.js')).OrbitControls;
}
export async function createGLTFLoader() {
  return (await import('./model-loader.js')).createGLTFLoader();
}
