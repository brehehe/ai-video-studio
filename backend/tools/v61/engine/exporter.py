"""Jembatan mesh Blender ke perender CPU, adaptasi dari HD30."""
import bpy
def export(folder,scene,camera,frames):
    import numpy as np, struct
    filmfile=open(folder/'studio.bin','wb')
    def emit_raw(*a):filmfile.write(struct.pack('<'+'I'*len(a),*a))
    def data_arr(src,attr,dim,typ=np.float32):
        data=np.empty(len(src)*dim,dtype=typ)
        src.foreach_get(attr,data)
        return data.reshape((-1,dim))
    objs=[o for o in scene.objects if o.type in ('MESH','CURVE','FONT')]
    lookup={}
    shapes=[]
    seq=[]
    for o in objs:
        if o.data not in lookup:
            lookup[o.data]=len(shapes)
            shapes.append(o)
        seq.append(lookup[o.data])
    emit_raw(len(shapes),len(objs),frames)
    dg=bpy.context.evaluated_depsgraph_get()
    for ob in shapes:
        obj=ob.evaluated_get(dg)
        m=obj.to_mesh()
        m.calc_loop_triangles()
        col=ob.data.materials[0].name.removeprefix("Warna ").split(".")[0]
        pts=data_arr(m.vertices,'co',3)
        tri=data_arr(m.loop_triangles,'vertices',3,np.int32)
        if m.polygons and all(p.use_smooth for p in m.polygons):
            ns=data_arr(m.vertices,'normal',3)
        else:
            co=data_arr(m.loops,'vertex_index',1,np.int32).reshape(-1)
            pts=pts[co]
            ns=data_arr(m.corner_normals,'vector',3)
            tri=data_arr(m.loop_triangles,'loops',3,np.int32)
        emit_raw(len(pts),len(tri),int(col.lstrip('!'),16),int(col.startswith('!')))
        np.concatenate([pts,ns],axis=1).tofile(filmfile)
        tri.tofile(filmfile)
        obj.to_mesh_clear()
    emit_raw(*seq)
    print('export',len(objs),len(shapes),flush=True)
    def exportpose():
        bpy.context.view_layer.update()
        mat=np.asarray([ob.matrix_world for ob in [camera,*objs]],dtype=np.float32)
        cam=camera.data
        if cam.type=='ORTHO':
            mat[0,:3,2]*=100+cam.ortho_scale
        elif cam.sensor_fit=='HORIZONTAL':
            mat[0,:3,2]*=(cam.lens/cam.sensor_width)*9/16
        mat[:,:3,:].tofile(filmfile)
    
    return filmfile,exportpose
