"""Studi tata adegan Bazar Sekolah. Blender 4.3.2. Pakai --background --factory-startup.
Membuat scene baru, tanpa impor aset. Menyimpan hanya di direktori output baru."""
import bpy, math, sys, argparse, random
from pathlib import Path
from mathutils import Vector
from math import pi, sin, cos, radians as rad
parser=argparse.ArgumentParser()
parser.add_argument('--out', required=True)
parser.add_argument('--frames', default='1,37,97')
parser.add_argument('--width', type=int, default=540)
parser.add_argument('--samples', type=int, default=6)
args=parser.parse_args(sys.argv[sys.argv.index('--')+1:])
out=Path(args.out).resolve()
out.mkdir(parents=True,exist_ok=True)
if any(out.iterdir()): raise RuntimeError('Pilih folder keluaran kosong untuk setiap revisi.')
if args.width%9 or args.width < 90: raise ValueError("Lebar harus kelipatan 9, minimal 90")
if not bpy.app.background: raise RuntimeError("Jalankan sebagai proses Blender terpisah dengan --background.")
bpy.ops.wm.read_factory_settings(use_empty=True)
sc=bpy.context.scene
sc.name="Bazar • uji pementasan 5 detik"
sc.render.engine='CYCLES'
sc.cycles.device="CPU"
sc.cycles.samples=args.samples
sc.cycles.use_denoising=False
sc.cycles.max_bounces=3
sc.cycles.sample_clamp_indirect=1.1
sc.cycles.sample_clamp_direct=3.8
sc.cycles.use_adaptive_sampling=False
sc.cycles.diffuse_bounces=2
sc.cycles.glossy_bounces=1
sc.render.resolution_percentage=100
sc.render.resolution_x=args.width
sc.render.resolution_y=args.width*16//9
sc.render.fps=24
sc.render.image_settings.file_format='PNG'
sc.frame_start=1
sc.frame_end=120
sc.render.filepath="//frames/"
sc.render.threads_mode='FIXED'
sc.render.threads=4
sc.view_settings.view_transform='AgX'
sc.view_settings.look='AgX - Medium High Contrast'
world=bpy.data.worlds.new("Langit")
world.use_nodes=True
world.node_tree.nodes.get('Background').inputs[0].default_value=(0.69,0.84,1,1)
world.node_tree.nodes.get('Background').inputs[1].default_value=0.47
sc.world=world
rng=random.Random(428)
materials={}
def rgb(h):
    return tuple(((int(h[i:i+2],16)/255+0.055)/1.055)**2.4 for i in (0,2,4))+(1,)
def mat(h):
    if h in materials:return materials[h]
    m=bpy.data.materials.new('Warna '+h)
    m.diffuse_color=rgb(h)
    m.use_nodes=True
    p=m.node_tree.nodes['Principled BSDF']
    p.inputs["Base Color"].default_value=rgb(h)
    p.inputs["Roughness"].default_value=.68 if h!='24192B' else .31
    materials[h]=m
    return m
def put(o,name,loc,p=None,h=None):
    o.name=name
    if p:o.parent=p
    o.location=loc
    if h:o.data.materials.append(mat(h))
    return o
def root(name,loc=(0,0,0),p=None):
    o=bpy.data.objects.new(name,None)
    sc.collection.objects.link(o)
    o.empty_display_size=.16
    return put(o,name,loc,p)
balls={}
def egg(n,loc,d,h,p=None):
    if h not in balls:
        bpy.ops.mesh.primitive_uv_sphere_add(segments=24, ring_count=16)
        o=bpy.context.object
        for pol in o.data.polygons:pol.use_smooth=True
        o.data.materials.append(mat(h))
        balls[h]=o.data
    else:
        o=bpy.data.objects.new(n,balls[h])
        sc.collection.objects.link(o)
    o.scale=d
    return put(o,n,loc,p)
def block(n,loc,d,h,p=None,r=.03):
    bpy.ops.mesh.primitive_cube_add(size=1)
    o=put(bpy.context.object,n,loc,p,h)
    for v in o.data.vertices:
        for k in range(3):v.co[k]*=d[k]
    if r:
        m=o.modifiers.new('Tepi lembut','BEVEL')
        m.width=min(r,min(d)*.45)
        m.segments=3
        o.modifiers.new('Normal','WEIGHTED_NORMAL')
    return o
def bar(n,a,b,r,h,p=None):
    v=Vector(b)-Vector(a)
    bpy.ops.mesh.primitive_cylinder_add(vertices=16,radius=r,depth=v.length)
    o=put(bpy.context.object,n,(Vector(a)+Vector(b))/2,p,h)
    o.rotation_euler=v.to_track_quat('Z','Y').to_euler()
    m=o.modifiers.new('Tepi','BEVEL')
    m.width=r*.29
    m.segments=2
    return o
def line(n,pts,r,h,p=None):
    c=bpy.data.curves.new(n,'CURVE')
    c.dimensions='3D'
    c.bevel_depth=r
    c.bevel_resolution=3
    sp=c.splines.new("BEZIER")
    sp.bezier_points.add(len(pts)-1)
    for q,pt in zip(sp.bezier_points,pts):
        q.co=pt
        q.handle_left_type=q.handle_right_type='AUTO'
    o=bpy.data.objects.new(n,c)
    sc.collection.objects.link(o)
    return put(o,n,(0,0,0),p,h)
def word(s,loc,size,h,p=None,back=False):
    c=bpy.data.curves.new('Tulisan '+s,'FONT')
    c.body=s
    c.extrude=.006
    c.offset=.005
    c.size=size
    c.align_x='CENTER'
    c.align_y='CENTER'
    o=bpy.data.objects.new(s,c)
    sc.collection.objects.link(o)
    o.rotation_euler=(pi/2,0,pi if back else 0)
    return put(o,s,loc,p,h)
def anim(o,k,rows):
    for f,value in rows:
        setattr(o,k,value)
        o.keyframe_insert(data_path=k,frame=f)
white,cream,navy,ink,teal='FFF8DE','FFE1A5','203457','24192B','078581'
orange,red,gold='FF621B','CC3441','FFB725'
wood='995036'
def person(cid,pos,size,turn,shirt,skin,hair,style=0,girl=False,pose='rest',adult=False):
    body=root(cid,pos)
    body['cast_id']=cid
    body.scale=(size,)*3
    body.rotation_euler.z=rad(turn)
    for s in [-1,1]:
        x=s*.15
        bar('Celana',(x,0,.61),(x*1.16,0,.21),.096,navy,body)
        block('Sepatu',(x*1.16,-.043,.127),(.23,.38,.18),shirt,body,.081)
        block('Sol',(x*1.16,-.064,.055),(.244,.403,.092),white,body,.043)
        for i in (0,1):
            block('Tali',(x*1.16,-.125+.07*i,.214),(.128,.029,.018),white,body)
    block('Kaus',(0,0,.84),(.589,.394,.65),shirt,body,.159)
    egg("Kerah",(0,-.021,1.125),(.17,.17,.071),white,body)
    if not adult:
        for s in [-1,1]:
            bar('Tali tas',(.205*s,-.145,1.085),(.191*s,-.195,.621),.036,teal if cid=='raka' else navy,body)
        block('Tas',(0,.222,.855),(.55,.28,.599),teal if cid=='raka' else navy,body,.115)
    if adult:
        block('Celemek',(0,-.18,.799),(.466,.08,.49),cream,body,.03)
    for s in [-1,1]:
        a=(s*.257,0,1.034)
        b=(s*.38,-.041,.794)
        c=(s*.392,-.125,.594)
        if pose=='point' and s==1:b=(.49,-.089,1.014);c=(.747,-.16,1.202)
        if pose=='think' and s==-1:b=(-.34,-.159,.866);c=(-.174,-.379,1.14)
        if pose=='queue' and s==1:b=(.363,-.084,.81);c=(.288,-.356,.929)
        bar('Lengan kaus',a,b,.108,shirt,body)
        egg('Siku',b,(.083,)*3,skin,body)
        bar('Lengan',b,c,.077,skin,body)
        egg('Tangan',c,(.101,.096,.115),skin,body)
        if pose=='point' and s==1:
            line('Telunjuk',[c,(.823,-.164,1.272),(.922,-.16,1.352)],.041,skin,body)
            egg('Ujung jari',(.922,-.16,1.352),(.041,)*3,skin,body)
        if pose=='queue' and s==1:
            block('Kupon',(.279,-.407,1.019),(.181,.036,.151),gold,body)
    head=root(cid+' • kepala',(0,-.015,1.538),body)
    if adult:head.scale=(.92,.94,.996)
    if girl:egg('Rambut belakang',(0,.1,-.001),(.525,.426,.528),hair,head)
    egg('Pipi',(0,0,0),(.496,.441,.485),skin,head)
    eyes=[]
    for s in [-1,1]:
        egg('Telinga',(.478*s,.009,-.058),(.102,.091,.118),skin,head)
        eye=root('Mata',(.184*s,-.396,-.021),head)
        eyes.append(eye)
        egg('Putih',(0,0,0),(.111,.056,.132),white,eye)
        look=.022 if pose=='point' else -.013 if pose=='think' else 0
        egg('Iris',(look,-.044,-.004),(.071,.031,.091),'63341F',eye)
        egg('Pupil',(look,-.061,.001),(.052,.03,.072),ink,eye)
        egg('Kilau',(look-.019,-.09,.033),(.018,.01,.021),'FFFFFF',eye)
        lift=.038 if (s==1 and pose=='point') else 0
        line('Alis',[(s*.086,-.395,.159+lift),(s*.185,-.365,.192+lift),(s*.272,-.331,.15+lift)],.024,hair,head)
        egg('Rona',(s*.294,-.34,-.14),(.06,.027,.027),'E67E63',head)
    egg('Hidung',(0,-.436,-.106),(.055,.051,.042),skin,head)
    if pose=='point':
        mouth=egg('Mulut',(0,-.408,-.194),(.063,.028,.064),'652D30',head)
        anim(mouth,'scale',[(1,(.068,.028,.053)),(91,(.068,.028,.053)),(100,(.116,.028,.066)),(120,(.104,.025,.038))])
    else:line('Senyum',[(-.099,-.396,-.174),(0,-.4,-.215),(.099,-.396,-.171)],.015,'683729',head)
    egg('Rambut',(0,.049,.23),(.516,.45,.338),hair,head)
    if style==0:
        for i in range(5):
            o=egg('Jambul',(-.31+.147*i,-.22,.384+.079*sin(i*.91)),(.141,.188,.221-.011*i),hair,head)
            o.rotation_euler.y=-.64
    elif style==1:
        for i in range(5):egg('Poni',(-.313+.157*i,-.253,.333+.05*sin(i)),(.152,.157,.165),hair,head)
        for s in [-1,1]:egg('Bob',(s*.443,-.008,-.046),(.104,.226,.388),hair,head)
        block('Jepit',(.339,-.369,.266),(.166,.063,.067),gold,head).rotation_euler.y=.43
    elif style==2:
        egg('Sanggul',(0,.231,.544),(.255,.232,.217),hair,head)
        egg('Belah',(.114,-.247,.351),(.367,.179,.168),hair,head).rotation_euler.y=.29
    elif style==3:
        egg('Poni',(-.14,-.236,.327),(.344,.166,.167),hair,head).rotation_euler.y=-.293
    else:
        egg('Topi',(0,.024,.396),(.537,.478,.261),shirt,head)
        egg('Pet',(0,-.379,.284),(.451,.297,.046),shirt,head)
    if cid=='bu_lina':
        for s in (-1,1):
            bpy.ops.mesh.primitive_torus_add(major_radius=.145,minor_radius=.015,major_segments=32,minor_segments=8)
            put(bpy.context.object,'Kacamata',(s*.18,-.465,-.003),head,ink).rotation_euler.x=pi/2
        bar('Jembatan',(-.04,-.467,0),(.04,-.467,0),.017,ink,head)
    f=rng.randrange(10,103)
    for e in eyes:anim(e,'scale',[(f-2,(1,1,1)),(f,(1,1,.084)),(f+3,(1,1,1))])
    ang=rng.uniform(-.16,.16)
    anim(head,'rotation_euler',[(1,(.024,ang,0)),(f,(.09,-ang,.18)),(120,(0,ang*.25,-.05))])
    if cid=='raka':
        head.animation_data_clear()
        anim(head,'rotation_euler',[(1,(-.09,.08,.07)),(28,(-.13,.07,.3)),(88,(-.069,.07,.076)),(98,(-.1,.115,.18)),(108,(-.23,-.09,.352)),(120,(-.21,-.073,.356))])
    return body

env=root("Halaman sekolah")
block('Tanah',(0,0,-.17),(50,42,.319),'E7BE82',env)
for i in range(-5,6):
    block('Ubin',(i*1.515,0,-.061),(1.501,16,.099),'E5BF94' if i%2 else 'EDD1A4',env,.018)
for i in range(-6,7):block('Nat',(0,i*1.54,-.009),(17,.014,.004),'C6A177',env,0)
for x in [-2.7,-.72,.72,2.7]:
    for i in range(12):block('Marka',(x,1.24-i*.72,.004),(.054,.46,.009),white,env)
for i in range(-6,7):
    x=i*2.7
    block('Sekolah',(x,7,2.39),(2.72,2.23,4.8),'F7BA68',env)
    block('Jendela',(x,5.873,2.48),(1.845,.16,2.43),'2F696B',env)
    for z in [1.28,3.6]:block('Bingkai',(x,5.733,z),(1.972,.196,.122),white,env)
    block('Kayu',(x,5.74,2.4),(.109,.116,2.37),white,env)
    block('Atap',(x,6.537,4.858),(2.73,2.73,.32),red,env)
for side in [-1,1]:
    x=side*5.13
    bar('Batang',(x,3,0),(x,3,5),.25,wood,env)
    for i in range(14):
        egg('Daun',(x+rng.uniform(-1.35,1.35),3+rng.uniform(-1,1),rng.uniform(3.3,6.1)),(1.3,1.4,1.1),rng.choice(['469853','A1C848','377360']),env)
block('Papan acara',(0,4.65,4.31),(6.63,.189,1.022),navy,env,.08)
word("BAZAR SEKOLAH",(0,4.534,4.31),.607,white,env)
for x in [-3.1,3.1]:bar('Tiang',(x,4.65,0),(x,4.65,4.81),.079,wood,env)
for i in range(13):
    x=(i-6)*.57
    z=4.902+.039*(i-6)**2
    bpy.ops.mesh.primitive_cone_add(vertices=3,radius1=0,radius2=.26,depth=.406)
    put(bpy.context.object,'Umbul',(x,3.87,z),env,[orange,red,teal,gold][i%4])
line('Tali',[(i*.57,3.87,5.105+.039*i**2) for i in range(-6,7)],.024,navy,env)
for x,h,letter in [(-1.71,'C64D2F','A'),(1.71,'087E76','B')]:
    patch=block('Petak '+letter,(x,-6.801,.006),(1.52,1.287,.014),h,env)
    lab=word(letter,(x,-6.86,.021),.945,white,env)
    lab.rotation_euler=(0,0,0)
for x,h,tag in [(-1.729,'E95134','A'),(1.729,teal,'B')]:
    stall=root('Loket '+tag,(x,2.377,0))
    block('Meja',(0,-.511,.604),(2.922,.811,1.209),h,stall,.095)
    block('Ambalan',(0,-.511,1.22),(3.036,.929,.137),cream,stall)
    block('Label',(0,-.952,.622),(1.023,.112,.712),white,stall,.05)
    word(tag,(0,-1.027,.639),.626,h,stall)
    for sign in (-1,1):bar('Pilar',(1.392*sign,0,.1),(1.392*sign,0,3.4),.062,wood,stall)
    for j in range(9):
        color=h if j%2==0 else white
        dx=(j-4)*.344
        block('Kanopi',(dx,.16,3.423),(.35,2.146,.149),color,stall).rotation_euler.x=.199
        block('Rumbai',(dx,-.89,3.16),(.347,.123,.309),color,stall,.05)
        egg('Lipatan',(dx,-.906,3.03),(.174,.062,.099),color,stall)
    dx=-.896
    block('Baki',(dx,-.499,1.385),(.82,.618,.241),wood,stall)
    for a in [-.233,0,.233]:
        for b in [-.13,.13]:egg('Buah',(dx+a,-.499+b,1.572),(.139,.141,.139),gold if a==0 else orange,stall)
    bar('Poros',(.77,-.58,1.274),(.77,-.58,2.026),.047,navy,stall)
    pivot=root('papan_'+tag,(.77,-.58,1.987),stall)
    block('Bingkai',(0,0,0),(1.33,.122,.748),white,pivot,.05)
    for k,hh,txt in [(-1,'087043','BUKA'),(1,'B72132','TUTUP')]:
        block('Warna',(0,k*.061,0),(1.253,.043,.663),hh,pivot,.02)
        word(txt,(0,k*.089,0),.347,white,pivot,k>0)
    if tag=='B':
        anim(pivot,'rotation_euler',[(1,(0,0,pi)),(59,(0,0,pi)),(79,(0,0,-.042)),(86,(0,0,0))])
skin=['DC8753','EDAB75','BB6B45','F4BD87','AB5D3D']
hair=['391D29','221E2B','4E2922','282136']
person('bu_lina',(-1.905,2.629,0),1.244,2,'0B8289',skin[1],hair[0],2,True,adult=True)
person('pak_rt',(1.514,2.669,0),1.269,-7,'4A65A8',skin[0],'494350',3,adult=True)
person('raka',(.046,-1.773,0),1.043,12,orange,skin[1],hair[0],0,False,'point')
person('sari',(2.19,-1.154,0),1.074,-25,'3289CB',skin[3],hair[2],1,True,'think')
for j,(x,y,t) in enumerate([(-1.46,.814,167),(-1.921,-.083,185),(-1.359,-1.104,154),(-1.939,-2.105,196),(-1.236,-3.13,133),(-2.051,-4.11,201),(-1.16,-5.038,162),(-1.94,-5.86,164)]):
    person('murid_%02d'%(j+1),(x,y,0),[.91,.954,.969,.92,1.01,.943,.982,1][j],t,
           ['4B83A9','DD6987','4B9399','6A70B4','E69D33','46AF86','DA7856','6565AB'][j],skin[j%5],hair[j%4],[3,1,4,0,2,3,1,4][j],j in (1,4,6),'queue')
def cam(n,loc,target,width,frame,ortho=False):
    data=bpy.data.cameras.new(n)
    camera=bpy.data.objects.new(n,data)
    sc.collection.objects.link(camera)
    camera.location=loc
    camera.rotation_euler=(Vector(target)-Vector(loc)).to_track_quat('-Z','Y').to_euler()
    data.sensor_fit="HORIZONTAL"
    if ortho:data.type='ORTHO';data.ortho_scale=width
    else:data.lens=36*(Vector(target)-Vector(loc)).length/width
    sc.timeline_markers.new(n,frame=frame).camera=camera
    return camera
sc.camera=cam('01 • Raka melihat papan',(.75,-16.93,7.55),(0,.014,1.17),7.69,1)
cam('02 • Peta antrean',(0,-4.008,15),(0,-1.704,0),7.818,33,True)
cam('03 • Putar papan B',(2.535,-.152,2.15),(2.499,1.82,1.967),1.78,55)
cam('04 • Reaksi Raka',(.492,-5.664,2.865),(.283,-1.771,1.413),1.972,89)
def light(n,loc,energy,sz,tint):
    data=bpy.data.lights.new(n,'AREA')
    data.energy=energy
    data.shape='DISK'
    data.size=sz
    data.color=tint
    o=bpy.data.objects.new(n,data)
    sc.collection.objects.link(o)
    o.location=loc
    o.rotation_euler=(-Vector(loc)).to_track_quat('-Z','Y').to_euler()
light('Mentari',(-4.4,-4.6,8.5),703,5,(1,.886,.738))
light('Pantulan',(5,-3,5.19),360,4,(.758,.861,1))
light('Pinggir',(1.2,4.1,8.1),606,4,(1,.865,.61))
sun=bpy.data.lights.new("Matahari",'SUN')
sun.energy=1.75
sun.angle=.18
sun.color=(1,.908,.78)
obj=bpy.data.objects.new("Matahari",sun)
sc.collection.objects.link(obj)
obj.rotation_euler=(rad(27),rad(-28),rad(-18))
sc.frame_set(1)
for screen in bpy.data.screens:
    for area in screen.areas:
        if area.type=='VIEW_3D':
            space=area.spaces.active
            space.overlay.show_overlays=False
            space.region_3d.view_perspective='CAMERA'
            space.shading.color_type='MATERIAL'
            space.shading.show_cavity=True
            space.shading.cavity_type='WORLD'

bpy.ops.wm.save_as_mainfile(filepath=str(out/"Bazar-Sekolah.blend"),compress=True)
for f in args.frames.split(','):
    if not f.strip():continue
    num=int(f)
    if num<1 or num>120:raise ValueError('Pilih frame Blender 1 sampai 120')
    sc.frame_set(num)
    sc.render.filepath=str(out/f"F{num:03}.png")
    bpy.ops.render.render(write_still=True)

