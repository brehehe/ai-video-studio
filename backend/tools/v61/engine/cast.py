"""Tokoh, kontrol wajah, ruas lengan dan sol. Koordinat lokal menghadap -Y."""
import bpy, math
from math import sin,cos,pi
from mathutils import Vector
from geometry import ball,box,cone,tube,group,material,link
Z=(0,0,0)
ink='251B2A'
navy='192841'
white='FFF8E6'
gold='FFC544'
dark='412333'

def control(name,p=Z,parent=None):
    root=group(p,parent)
    root.name=name
    root.empty_display_size=.045
    return root

def text(word,p,size,color,parent):
    font=bpy.data.curves.new(word,'FONT')
    font.body=word
    font.size=size
    font.align_x='CENTER'
    font.align_y='CENTER'
    font.extrude=.001
    font.materials.append(material(color))
    ob=link(font,word,p,parent)
    ob.rotation_euler.x=pi/2
    return ob

def span(obj,a,b):
    d=Vector(b)-Vector(a)
    obj.location=Vector(a)+d/2
    obj.scale.z=d.length/2+.008
    obj.rotation_euler=d.to_track_quat('Z','Y').to_euler()
    return obj

def bar(a,b,r,c,par):
    return span(cone(Z,(r,r,1),c,par),a,b)

def cap_lid(eye,c):
    verts,faces=[],[]
    for j in range(10):
        a=pi/2*j/9
        for i in range(32):
            b=i*pi/16
            verts.append((cos(b)*cos(a),sin(b)*cos(a),sin(a)))
            if j:
                k=(j-1)*32
                n=(i+1)%32
                faces.append((k+i,k+n,k+32+n,k+32+i))
    m=bpy.data.meshes.new('Kelopak')
    m.from_pydata(verts,[],faces)
    m.materials.append(material(c))
    for f in m.polygons:f.use_smooth=True
    ob=link(m,'Kelopak',Z,eye)
    ob.scale=(.077,.077,.077)
    return ob

class Actor:
    def __init__(self,row,variant=0):
        self.id=k=row['id']
        self.variant=variant
        self.guard=g=row['type']=='satpam'
        self.adult=a=row['type']!='anak'
        self.style=style=row['hair']
        self.root=root=control(k)
        root['version']=row['version']
        root['kegiatan']=row['activity']
        self.skin=c=('DD8854' if g else ['FFAB72','F29963','D77E51','F5A369'][variant%4])
        self.shirt=shirt=row['shirt']
        self.hair=hair=['462639','372335','64342B','321F2C'][variant%4]
        self.hip=hip=.925 if a else .545
        self.chest=ch=control(k+'.badan',(0,0,hip),root)
        self.h=ht=.91 if a else .60
        self.head=head=control(k+'.kepala',(0,0,ht),ch)
        if g: head.scale=(1.03,1.02,1.08)
        self.face()
        self.costume()
        self.feet={}
        self.hands={}
        self.links={}
        for side,name in [(-1,'R'),(1,'L')]:
            shoe=control(k+'.foot.'+name+'.sole',(side*(.173 if a else .116),0,0),root)
            self.feet[side]=shoe
            shoe.scale=(1,1,1) if a else (.82,.82,.82)
            box((0,-.008,.024),(.098,.182,.024),navy if g else white,.014,shoe)
            box((0,-.008,.062),(.094,.178,.048),ink if g else shirt,.019,shoe)
            ball((0,.028,.091),(.089,.146,.08),ink if g else shirt,shoe)
            for j in range(3):
                tube([(-.052,-.087+j*.025,.115+.011*j),(0,-.087+j*.025,.127+.011*j),(.052,-.087+j*.025,.115+.011*j)],.006,'465069' if g else white,shoe)
            s=.092 if a else .068
            pants='1C2B46' if a else '204369'
            thigh=cone(Z,(s,s,1),pants,root,(.91,1.09))
            calf=cone(Z,(s*.84,s*.84,1),pants if a else c,root,(.86,1.07))
            knee=ball(Z,(s*.91,s*.91,s*.91),pants,root)
            shoulder=(side*(.237 if a else .142),0,.552 if a else .328)
            joint=ball(shoulder,(s,s,s),shirt,ch)
            sleeve=cone(Z,(s,s,1),shirt,ch,(1,.87))
            forearm=cone(Z,(s*.69,s*.69,1),c,ch,(1,.81))
            elbow=ball(Z,(s*.77,)*3,c,ch)
            hand=control(k+'.hand.'+name+'.grip',Z,ch)
            self.hands[side]=hand
            self.links[side]=(thigh,calf,knee,shoulder,sleeve,forearm,elbow)
            hand.scale=(1,)*3 if a else (.8,)*3
            ball(Z,(.064,.043,.067),c,hand)
            for j in range(4):
                finger=control(k+'.'+name+'.jari'+str(j+1),((j-1.5)*.026,-.012,-.031),hand)
                ball((0,0,-.021),(.016,.018,.039-.004*abs(1-j)),c,finger)
                finger.rotation_euler.x=-1.16 if g else -.25
            ball((-side*.049,-.025,.008),(.024,.027,.047),c,hand,(.26,side*.7,0))
        if g:self.writing()
        self.pose(260)

    def face(self):
        head=self.head
        c=self.skin
        g=self.guard
        hair=self.hair
        style=self.style
        ball((0,.012,.018),(.252,.221,.25),c,head)
        ball((0,-.018,-.078),(.234,.198,.154),c,head)
        self.eyes=[]
        for sign in [-1,1]:
            ball((.242*sign,0,-.034),(.05,.039,.073),c,head)
            ball((.256*sign,-.032,-.035),(.023,.013,.04),'CE654E',head)
            eye=control('Mata',(.096*sign,-.171,.006),head)
            ball(Z,(.073,)*3,'FFFDF2',eye)
            iris=control('Arah lihat',Z,eye)
            ball((0,-.066,0),(.047,.016,.05),'55272A',iris)
            ball((0,-.074,-.002),(.04,.014,.044),'914122',iris)
            ball((0,-.08,.004),(.033,.014,.04),'221722',iris)
            ball((-.014,-.093,.023),(.012,.004,.012),'!FFFFFF',iris)
            ball((.018,-.092,-.01),(.005,.003,.005),'!FFEEE2',iris)
            lid=cap_lid(eye,c)
            brow=control('Alis',(.101*sign,-.21,.095),head)
            ball(Z,(.061,.015,.019 if g else .014),hair,brow,(0,.12*sign,.31*sign))
            self.eyes.append((iris,lid,brow,sign))
            for i in range(3):
                x=.118+i*.014
                ball((x*sign,-.19+i*.008,-.077+.004*(i%2)),(.004,.004,.004),'D86F56',head)
        ball((0,-.225,-.054),(.039,.038,.03),'EF9055',head)
        self.mouth=control('Rahang',(0,-.209,-.123),head)
        ball(Z,(.049,.012,.035),'492033',self.mouth)
        ball((0,-.009,-.014),(.031,.007,.014),'FB6671',self.mouth)
        if g:
            for sign in (-1,1):
                ball((sign*.038,-.215,-.097),(.052,.013,.019),ink,head,(0,.22*sign,.12*sign))
            cone((0,.005,.201),(.271,.247,.099),navy,head,(1,.9))
            cone((0,0,.15),(.273,.25,.019),'3E5879',head)
            ball((0,-.204,.15),(.243,.133,.019),navy,head)
            ball((0,-.245,.221),(.04,.012,.041),gold,head)
            box((0,-.258,.22),(.015,.004,.015),'D88D23',.003,head,(0,.785,0))
        elif self.adult:
            ball((0,.055,.012),(.301,.266,.319),'504783',head)
            for sign in [-1,1]:
                ball((.233*sign,.008,-.06),(.064,.16,.245),'655AA2',head)
            ball((0,-.161,.196),(.217,.063,.077),'655AA2',head)
        else:
            ball((0,.056,.104),(.268,.228,.206),hair,head)
            for i in range(-2,3):
                ball((.087*i,.036*i*i-.154,.2-.012*i*i),(.085,.103,.12),hair,head,(.1,-.62,0))
            if style=='jambul':
                for i in range(3):
                    ball((-.064+i*.066,-.089,.28+i*.018),(.061,.095,.138),hair,head,(.24,-.92,0))
                ball((-.096,-.186,.181),(.137,.046,.063),hair,head,(.02,-.38,0))
            if style=='cepak':
                for i in (-1,0,1):
                    ball((.122*i,-.174,.166-.02*abs(i)),(.079,.049,.055),hair,head,(0,.36*i,0))
            if style=='bob':
                ball((0,.14,-.035),(.288,.172,.287),hair,head)
                for sign in [-1,1]:
                    ball((sign*.236,.012,-.031),(.061,.141,.219),hair,head,(.1,.11*sign,0))
                for i in range(2):
                    box((.195,-.164,.149+i*.032),(.05,.014,.01),gold if self.id=='sari' else 'FF728A',.009,head,(0,.47,.31))

    def costume(self):
        ch=self.chest
        g,a=self.guard,self.adult
        c=self.shirt
        w=.242 if a else .155
        z=.618 if a else .401
        d=.158 if a else .111
        cone((0,0,z/2),(w,d,z/2),c,ch,(.92,1))
        ball((0,0,z),(.98*w,.98*d,.064),c,ch)
        cone((0,0,z+.06),(.089,.081,.074),self.skin,ch)
        cone((0,0,z+.043),(.123,.106,.019),navy if g else white,ch)
        ball((0,0,-.013),(w*.901,d*.87,.091),navy,ch)
        if not a:
            # Lis dan panel samping seragam.
            cone((0,0,.006),(w*.95,d*.958,.012),c,ch)
            for side in [-1,1]:
                bar((side*.104,-.063,.32),(side*.139,-.042,.028),.007,'36D8BF',ch)
        if g:
            box((0,-.16,.36),(.005,.005,.232),'182643',.003,ch)
            for i in range(4):
                ball((0,-.167,.181+i*.101),(.009,.005,.009),gold,ch)
            for side in [-1,1]:
                box((side*.126,-.13,.384),(.073,.012,.065),'395C83',.009,ch,(0,0,.32*side))
                box((side*.126,-.146,.426),(.075,.012,.019),navy,.005,ch,(0,0,.32*side))
                box((side*.213,0,.637),(.072,.044,.014),navy,.007,ch)
                for j in range(2):
                    box((side*(.235+j*.021),0,.654),(.006,.039,.005),gold,.003,ch)
            cone((0,0,.072),(.232,.156,.044),ink,ch)
            box((0,-.156,.073),(.056,.014,.034),gold,.009,ch)
            text('SATPAM',(.109,-.162,.504),.031,white,ch).rotation_euler.z=.28
        elif a:
            ball((0,-.073,.657),(.24,.14,.158),'655AA2',ch)
            box((.09,-.213,.587),(.025,.02,.035),gold,.01,ch)
        else:
            cone((0,0,.058),(w*.944,d*.95,.016),'32CDCA',ch)
            cone((0,0,.091),(w*.95,d*.957,.007),white,ch)
            text('07' if self.id=='raka' else ('12' if self.id=='sari' else str(self.variant+11)), (0,-.113,.241),.105,white,ch)
            for sign in [-1,1]:
                bar((sign*.102,-.082,.359),(sign*.141,-.042,.316),.013,'28CED0',ch)

    def writing(self):
        self.book=b=control('book_01',(.021,-.347,.39),self.chest)
        box(Z,(.191,.121,.016),'AE4831',.012,b)
        box((0,0,.018),(.18,.113,.009),white,.006,b)
        box((0,0,.029),(.003,.112,.002),'DCB97B',0,b)
        for j in range(6):
            box((0,j*.026-.065,.028),(.15,.001,.001),'93AAC0',0,b)
        self.pen=p=control('pen_01',Z,b)
        bar(Z,(-.09,.014,.188),.011,'182A3E',p)
        bar((-.076,.012,.156),(-.084,.013,.174),.013,gold,p)
        p.location=(-.044,0,.03)

    def pose(self,f,trajectory=None):
        a=self.adult
        guard=self.guard
        delta=f-336
        start={'raka':0,'sari':12,'murid_05':18,'murid_06':27}.get(self.id,8)
        u=delta-start
        surprise=ease(u,0,7)-.26*ease(u,11,21)
        turn=ease(u,2,13)
        jaw=ease(u,5,13)-.38*ease(u,26,36)
        w=trajectory['weight'] if trajectory else 0
        ch=self.chest
        ch.location=(w*.079,0,self.hip+.004*sin(f*.14)-w*.03+surprise*.025)
        ch.rotation_euler=(.045+.052*w if guard else .085*surprise,.046*w if guard else .055*turn,0)
        if guard:
            peek=ease(f,264,269)-ease(f,291,300)
            self.head.rotation_euler=(.218+.083*peek,.051*w,-.08-.24*peek)
            self.pen.location=(0,.052+.009*sin(f*2.3)-.00126*(f-264),.03)
            # Angkat ujung pena saat kembali ke awal baris.
            stroke=f%26
            self.pen.location.x=-.13+.105*(ease(stroke,0,20)-ease(stroke,20,25))
            self.pen.location.z=.03+.023*sin(pi*ease(stroke,20,25))
            gaze=-.131-.153*peek
            down=.365
            blink=ease(f,300,303)-ease(f,303,306)
            jaw=.08
        else:
            gaze=.255
            yaw=.18+.17*turn
            if self.id=='sari':
                yaw=.15-.72*turn
                gaze=.26-.51*ease(u,0,5)
            if self.id.startswith('murid'):
                yaw=-.15+.82*turn
                gaze=-.16+.55*ease(u,0,5)
            self.head.rotation_euler=(.015-.11*turn,.07*sin(f*.086)+.05*turn,yaw)
            down=.065-.15*surprise
            blink=(ease(u,19,21)-ease(u,21,24)) if self.id!='raka' else 0
        for iris,lid,brow,sign in self.eyes:
            iris.rotation_euler=(down,0,gaze-.038*sign)
            lid.rotation_euler.x=-1.14-.22*surprise+blink*1.66
            brow.location.z=.096+.038*surprise+.009*w*sign
            brow.rotation_euler.y=sign*(.06+.21*surprise)
        self.mouth.scale=(1-.42*jaw,1,.21+1.15*jaw)
        for sign in [-1,1]:
            thigh,calf,knee,sh,sleeve,forearm,elbow=self.links[sign]
            foot=self.feet[sign]
            if trajectory:
                pos=trajectory['right' if sign<0 else 'left']
                foot.location=Vector(pos)-self.root.location
            hip=Vector((sign*(.143 if a else .095),0,0))+ch.location
            ankle=foot.location+Vector((0,.051,.106 if a else .078))
            mid=(ankle+hip)/2
            # Dua ruas sama panjang, lutut mengarah ke depan.
            line=ankle-hip
            pole=Vector((0,-1,0))
            pole=(pole-line.normalized()*pole.dot(line.normalized())).normalized()
            mid+=pole*math.sqrt(max(0,(.419 if a else .242)**2-line.length_squared/4))
            span(thigh,hip,mid)
            span(calf,mid,ankle)
            knee.location=mid
            if guard:
                hand=self.book.location+(self.pen.location+Vector((-.041,.01,.076)) if sign<0 else Vector((.18,-.034,-.023)))
                bend=Vector((sign*.307,-.116,.275))
            else:
                offset=self.root.get('offset',0)
                stretch=self.root['kegiatan']=='peregangan'
                lift=1 if stretch or (a and sign>0) else (.28+.14*sign)*surprise if self.id=="raka" else .075*surprise
                if self.root['kegiatan']=='kerucut' and sign>0:lift=.45
                hand=Vector((sign*(.194+.253*lift),-.047-.136*lift,.015+.415*lift+.016*sin((f+offset)*.19)))
                if a:hand*=1.45
                bend=(Vector(sh)+hand)/2+Vector((.029*sign,.038,-.055*lift))
            self.hands[sign].location=hand
            span(sleeve,sh,bend)
            elbow.location=bend
            span(forearm,bend,hand)

