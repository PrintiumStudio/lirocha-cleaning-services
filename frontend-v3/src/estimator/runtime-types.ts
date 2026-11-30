// The existing r187 runtime is a separately reviewed local ES module, not a new npm dependency.
export interface Vec {set(x:number,y:number,z:number):void; }
export interface Disposable {dispose():void;}
export interface Object3D {position:Vec;rotation:{x:number;y:number;z:number};scale:Vec;add(...o:Object3D[]):void;remove(...o:Object3D[]):void;children:Object3D[];castShadow:boolean;receiveShadow:boolean;}
export interface Camera extends Object3D {left:number;right:number;top:number;bottom:number;lookAt(x:number,y:number,z:number):void;updateProjectionMatrix():void;}
export interface Render {setSize(w:number,h:number,updateStyle?:boolean):void;setPixelRatio(n:number):void;setClearColor(color:string,alpha?:number):void;shadowMap:{enabled:boolean;type:unknown};render(scene:Object3D,camera:Camera):void;dispose():void;forceContextLoss?():void;}
export interface Mesh extends Object3D {geometry:Disposable;material:Disposable;}
type Ctor<T,A extends unknown[]=unknown[]> = new (...args:A)=>T;
export interface Runtime {
 revision:string;createRenderer(canvas:HTMLCanvasElement,options?:{antialias?:boolean;alpha?:boolean;preserveDrawingBuffer?:boolean}):Render|null;
 Scene:Ctor<Object3D,[]>;Group:Ctor<Object3D,[]>;OrthographicCamera:Ctor<Camera,[number,number,number,number,number,number]>;
 BoxGeometry:Ctor<Disposable,[number,number,number]>;CylinderGeometry:Ctor<Disposable,[number,number,number,number]>;SphereGeometry:Ctor<Disposable,[number,number,number]>;
 MeshStandardMaterial:Ctor<Disposable,[{color:string;roughness:number;metalness:number}]>;Mesh:Ctor<Mesh,[Disposable,Disposable]>;
 AmbientLight:Ctor<Object3D,[string,number]>;DirectionalLight:Ctor<Object3D&{shadow:{mapSize:{width:number;height:number};camera:{left:number;right:number;top:number;bottom:number;near:number;far:number};bias:number;normalBias:number}},[string,number]>;
 PCFSoftShadowMap:unknown;
}
export async function loadRuntime():Promise<Runtime>{
 const path='/assets/three/r187/runtime.js';
 const runtime=await import(/* @vite-ignore */ path) as Runtime;
 if(String(runtime.revision)!=='187'||typeof runtime.createRenderer!=='function')throw Error('Unexpected local 3D runtime');
 return runtime;
}
