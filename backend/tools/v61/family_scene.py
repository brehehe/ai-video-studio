"""Panggung rumah dalam satuan Blender. Meja, peralatan, dan koreografi kontak tangan."""
from math import sin,cos,pi
from geometry import box, ball, cone, group, tube
from mathutils import Vector

KINDS={'wajan','beras','sutil','uang','pot','tunas'}


def object_mesh(g,k):
    def block(p,s,c,b=.005):
        return box(p,s,c,b,g)
    if k=='wajan':
        block((0,0,.042),(.29,.24,.04),'31455D',.023)
        cone((0,0,.10),(.218,.218,.025),'FFAE29',g)
        cone((0,0,.164),(.265,.265,.059),'282038',g,(.58,1))
        cone((0,0,.221),(.267,.267,.009),'8093A0',g)
        cone((0,0,.231),(.25,.25,.004),'3D3450',g)
        block((-.326,0,.208),(.109,.037,.023),'AE5F2B',.012)
        ball((.19,-.24,.05),(.035,.019,.031),'F95343',g)
    if k=='beras':
        ball((0,0,.012),(.205,.198,.03),'F4D887',g)
        for i in range(51):
            a=i*2.39996
            r=.197*(i/51)**.5
            ball((r*cos(a),r*sin(a),.051-.025*(r/.2)**2),(.023,.010,.011),
                 ['FFF7DC','FFFCF0','F4E4BF'][i%3],g,(0,.17*sin(i),a))
    if k=='sutil':
        block((0,0,-.035),(.015,.016,.073),'9A502C')
        block((0,0,-.106),(.046,.016,.042),'DC9343',.013)
        for x in (-.019,0,.019):
            block((x,-.016,-.106),(.003,.003,.022),'8F4926',.002)
    if k=='pot':
        cone((0,0,.112),(.195,.195,.112),'CA5235',g,(.76,1))
        cone((0,0,.220),(.213,.213,.029),'FF9561',g)
        cone((0,0,.251),(.192,.192,.01),'603929',g)
        cone((0,0,.124),(.177,.177,.011),'FEBC77',g)
        for i in range(12):
            ball((.12*cos(i*2.4),.12*sin(i*2.4),.262),(.028,.024,.014),'8F5039',g)
    if k=='uang':
        block((0,0,0),(.134,.008,.071),'13886A')
        block((0,-.009,0),(.122,.002,.059),'98F0AD',.002)
        ball((0,-.014,0),(.052,.006,.052),'238960',g)
        from cast import text
        text('Rp',(0,-.022,0),.052,'F9FFDF',g)
        for i in (-1,1):
            ball((i*.084,-.014,0),(.014,.004,.014),'36B680',g)
    if k=='tunas':
        tube([(0,0,0),(.013,0,.12),(-.04,0,.24)],.01,'208958',g)
        for x,z in [(-1,.14),(1,.085),(1,.22)]:
            ball((x*.064,0,z+.034),(.084,.024,.033),'76C539' if x>0 else '32A554',g,(0,-x*.51,0))
        for x in [-.055,.045]:
            ball((x,-.025,.126),(.022,.025,.067),'F13A21',g,(0,.3,0))


def decorate(g,k):
    def block(p,s,c,b=.006):
        return box(p,s,c,b,g)
    if k=='dapur':
        block((0,1.74,1.4),(5,.06,3),'8CD7C8')
        for i in range(-9,10):
            for j in range(4):
                block((i*.255,1.66,.65+j*.25),(.125,.02,.121),'BDECE0' if (i+j)%2 else 'D7F4DC')
        for x in [-1.35,-.45,.45,1.35]:
            block((x,1.48,1.88),(.443,.17,.384),'AD5035',.021)
            block((x,1.30,1.88),(.408,.01,.34),'ED8550')
            block((x,1.26,1.64),(.10,.019,.016),'FFDB99')
        block((0,1.32,.64),(4,.31,.06),'F2AB64')
        for i,c in enumerate(['DC4547','EDBD47','1C977C','CF5550','EEA741','38998D']):
            x=-1.23+i*.46
            cone((x,1.29,.81),(.077,.077,.11),c,g)
            cone((x,1.29,.933),(.08,.08,.017),'FAEDC9',g)
            cone((x,1.29,.824),(.078,.078,.039),'FCEAC4',g)
    if k=='kebun':
        from assets_world import _house,_tree,_fence
        _house(g,.6,3.6,1.6,'F9CD89','D65235',door='146A77')
        _tree(g,-1.12,1.54,1.35)
        _tree(g,1.27,1.75,1.2)
        _fence(g,-2.6,2.6,1.12,.43)
        for i in range(-10,11):
            x=i*.15
            ball((x,.81,.635+.06*cos(i*2)),(.19,.13,.16),'659F4F' if i%2 else '8ABF40',g)
            ball((x,.676,.72+.09*sin(i)),(.041,.026,.042),'FFD438' if i%2 else 'F25C65',g)
    block((0,-.55,.32),(2.9,.215,.306),'994D33')
    for i in range(-10,11):
        block((i*.235,-.78,.32),(.115,.019,.301),['B5673D','C17646','D78C52'][i%3])
    block((0,-.498,.63),(2.94,.362,.046),'F8AD5A',.016)
    block((0,-.85,.578),(2.94,.013,.013),'86401C')


def stage(k,sh,advance,t,si,total,actors,cast,xpos):
    # Benda di meja mengikuti titik genggam dari pose IK.
    base=(-.07,-.439,.676)
    if k in ('pot','wajan'):
        return base,0,1
    if k=='beras':
        return (-.07+.014*sin(t*5),-.439,.914+.006*abs(sin(t*7))),t*1.65,1
    if k=='tunas':
        a=min(1,max(0, (si-total+3+advance)*2.3))
        return (-.07,-.44,.93),0,.001+.999*a*a*(3-2*a)
    if not cast:
        return base,0,1
    a=actors[cast[0]]
    grip=a.root.matrix_basis @ a.chest.matrix_basis @ a.hand[1].location
    if k=='sutil':
        return tuple(grip),.16*sin(t*4),1
    if k=='uang':
        if si<2:
            return (grip.x,grip.y-.036,grip.z+.064),-.12,1
        if si==2 and advance<.68:
            u=min(1,advance/.68)
            # Lepas dari tangan dan tenggelam ke dalam tanah pada bunyi koin.
            a=u*u*(3-2*u)
            return (grip.x*(1-a)-.07*a,(grip.y-.036)*(1-a)-.439*a,
                    (grip.z+.064)*(1-u*u)+.837*u*u+.075*sin(u*3.14159)), -.12*(1-u),1
        return (-.07,-.439,.861),0,.001
    return base,0,1
