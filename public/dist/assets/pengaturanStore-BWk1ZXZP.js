import{f as e}from"./vendor-form-B6PCBoh3.js";import{i as t,t as n}from"./api-BsC_msI1.js";var r=null,i=null;async function a(e=!1){return r&&!e?r:(i&&!e||(i=(async()=>{try{let e=(await n.get(`/mutabaah/enterprise/agendas`,{params:{per_page:100,is_active:!0}})).data?.data||[];if(Array.isArray(e)&&e.length>0)return r=e,e}catch{try{let e=(await n.get(`/mutabaah/options`)).data?.data?.agendas||[];if(Array.isArray(e)&&e.length>0)return r=e,e}catch{}}return r||[]})()),i)}function o(e,t){if(!e&&!t)return!1;if(e?.program_type===`boarding`||e?.program===`boarding`)return!0;if(e?.program_type===`fullday`||e?.program===`fullday`)return!1;if(typeof e?.isBoarding==`boolean`)return e.isBoarding;if(typeof e?.is_boarding==`boolean`)return e.is_boarding;let n=String(e?.education_unit?.name||e?.unitName||e?.unit_name||(typeof e?.unit==`string`?e.unit:e?.unit?.name)||t?.name||t?.code||``).toUpperCase(),r=String(e?.class||e?.className||e?.kelas?.nama_kelas||``).toUpperCase();if((n.includes(`TK`)||n.includes(`SD`)||n.includes(`PAUD`)||n.includes(`TAUD`)||n.includes(`PLAYHOUSE`)||n.includes(`FULLDAY`))&&!n.includes(`PONPES`)&&!n.includes(`PESANTREN`)&&!n.includes(`MAHAD`))return!1;if(n.includes(`PONPES`)||n.includes(`PESANTREN`)||n.includes(`MAHAD`)||n.includes(`MA'HAD`)||n.includes(`BOARDING`)||n.includes(`KULLIYATUL`)||r.includes(`PONPES`)||r.includes(`BOARDING`))return!0;let i=String(e?.asrama||e?.dorm||``).trim();return!!(i&&i!==`-`&&i!==`None`&&i.toUpperCase()!==n&&(i.toUpperCase().includes(`ASRAMA`)||i.toUpperCase().includes(`KAMAR`)||i.toUpperCase().includes(`DORM`)||i.toUpperCase().includes(`GEDUNG`)))}function s(e){let t=e?typeof e==`string`&&!e.includes(`T`)?new Date(`${e}T00:00:00`):new Date(e):new Date,n=t.getDay(),r=n===0?-6:1-n,i=new Date(t);return i.setDate(t.getDate()+r),[`Senin`,`Selasa`,`Rabu`,`Kamis`,`Jumat`,`Sabtu`,`Ahad`].map((e,t)=>{let n=new Date(i);n.setDate(i.getDate()+t);let r=String(n.getDate()).padStart(2,`0`),a=String(n.getMonth()+1).padStart(2,`0`),o=n.getFullYear();return{dayName:e,dateShort:`${r}/${a}`,fullDate:`${o}-${a}-${r}`,headerLabel:`${e}/`}})}function c(e,t=null){let n=t||r;if(Array.isArray(n)&&n.length>0){let t=[],r=[];return n.forEach((n,i)=>{let a=String(n.category?.name||n.category||``).toUpperCase(),o={no:n.sort_order||i+1,code:n.code||`AGENDA-${i+1}`,name:n.name,displayName:n.name,category:a.includes(`SHALAT`)||a.includes(`SHOLAT`)?`Sholat`:`Mutaba'ah Yaumiyyah`,scope:n.scope||(e?`dorm`:`school`),role:n.role||(e?`Musyrif`:`Ustadz`)};a.includes(`SHALAT`)||a.includes(`SHOLAT`)?t.push(o):r.push(o)}),{sholat:t,yaumiyyah:r}}return!r&&!i&&a().catch(()=>{}),{sholat:[`Tahajjud/Witir`,`Subuh`,`Zuhur`,`Ashar`,`Maghrib`,`Isya`].map((t,n)=>({no:n+1,code:`SHALAT-${n+1}`,name:t,displayName:e?`${t} Berjamaah di Masjid`:t,category:`Sholat`})),yaumiyyah:(e?[`Wudhu sebelum Tidur`,`Doa & Zikir sebelum Tidur`,`Doa Bangun Tidur`,`Shalat Sunnah Fajar`,`Zikir Pagi Al-Ma’tsurat`,`Sedekah Subuh`,`Shalat Dhuha`,`Menebar Salam`,`Rawatib Zuhur`,`Qobliyah Ashar`,`Zikir Petang`,`Rawatib Maghrib`,`Piket Kebersihan Kamar`,`Adab Makan & Tidur`,`Muthala’ah Malam`,`Muraja’ah Halaqah`,`Surat Al-Kahfi`,`Puasa Sunnah`]:[`Wudhu sebelum Tidur`,`Doa & Zikir sebelum Tidur`,`Doa Bangun Tidur`,`Shalat Sunnah Fajar`,`Zikir Pagi`,`Sedekah`,`Salam Orang Tua`,`Doa Keluar Rumah`,`Doa Naik Kendaraan`,`Shalat Dhuha`,`Menebar Salam`,`Rawatib Zuhur`,`Qobliyah Ashar`,`Zikir Sore`,`Rawatib Maghrib`,`Mendoakan Orang Tua`,`Muraja’ah Bersama Orang Tua`,`Surat Al-Kahfi`,`Puasa Sunnah`]).map((t,n)=>({no:n+7,code:`YAUMIYYAH-${n+1}`,name:t,displayName:t,category:`Mutaba'ah Yaumiyyah`,scope:e?`dorm`:`home`,role:e?`Musyrif`:`Ortu`}))}}function l(e){return e?{left:`Musyrif`,right:`Ustadz`}:{left:`Ustadz`,right:`Ortu`}}function u(){try{let e=`http://localhost:8000/api`;if(e.startsWith(`http://`)||e.startsWith(`https://`))return new URL(e).origin}catch{}return typeof window<`u`&&window.location?.origin?window.location.origin:``}function d(e){if(!e||typeof e!=`string`)return``;if(e.startsWith(`data:image`)||e.startsWith(`blob:`)||e.startsWith(`http://`)||e.startsWith(`https://`))return e;let t=u(),n=typeof window<`u`?window.location.origin:``,r=e.startsWith(`/`)?e:`/${e}`;return r.startsWith(`/storage`)?t?`${t}${r}`:r:`${n}${r}`}function f(e){if(e&&String(e).trim())return d(e);try{let e=typeof localStorage<`u`?JSON.parse(localStorage.getItem(`pengaturan_dashboard`)||`{}`):{},t=e?.logo_url||e?.logoUrl||e?.print_logo_url||e?.site_logo||e?.logo;if(t&&String(t).trim())return d(t)}catch{}return``}function p(){let e={};try{typeof localStorage<`u`&&(e=JSON.parse(localStorage.getItem(`pengaturan_dashboard`)||`{}`))}catch{}let t=(e?.school_name||e?.application_name||``).trim(),n=(e?.address||e?.footer_text||``).trim(),r=(e?.phone||``).trim(),i=(e?.sk_pendirian||``).trim(),a=(e?.motto||``).trim(),o=e?.logo_url?d(e.logo_url):null;return{isUnitScope:!1,code:`YAYASAN`,name:t,formalName:t?t.toUpperCase():``,unitName:t?t.toUpperCase():``,level:`YAYASAN`,unitType:`Yayasan`,logoUrl:o,npsn:``,skPendirian:i,izinOperasional:i,address:n,phone:r,motto:a,city:``}}var m=`dareliman_education_units_db_cache`,h=[],g={YAYASAN:p()};function _(e){if(!e)return null;let t=e.metadata||{},n=(e.name||e.nama||e.unit_name||e.unitName||t.name||t.nama||``).trim(),r=String(e.code||e.kode||``).trim(),i=String(e.level||t.jenjang||``).trim(),a=e.logo_url||t.logo_url||t.logo||(t.logo_path?`/storage/${t.logo_path.replace(/^\//,``)}`:null)||null;return{id:e.id,isUnitScope:!0,code:r,name:n||`Unit Pendidikan`,formalName:t.formal_name||(n?n.toUpperCase():`UNIT PENDIDIKAN`),unitName:(n||`UNIT PENDIDIKAN`).toUpperCase(),level:i,unitType:t.singkatan||t.unit_type||(n?n.split(` `)[0]:`Unit`),logoUrl:a?d(a):null,npsn:t.npsn||e.npsn||``,skPendirian:t.sk_pendirian||``,izinOperasional:t.izin_operasional||t.sk_pendirian||``,address:t.address||e.address||``,phone:t.phone||e.phone||``,motto:t.motto||t.slogan||``,city:t.city||e.city||``,raw:e}}function v(e){if(Array.isArray(e)&&(h=e,g.YAYASAN=p(),e.forEach(e=>{if(!e)return;let t=_(e);if(t){if(e.id&&(g[String(e.id)]=t),t.code){g[t.code.toUpperCase()]=t;let e=t.code.replace(/[-_0-9]/g,``).toUpperCase();e&&!g[e]&&(g[e]=t)}t.name&&(g[t.name.toUpperCase()]=t)}}),typeof localStorage<`u`))try{localStorage.setItem(m,JSON.stringify(e))}catch{}}async function y(){try{if(typeof localStorage<`u`){if(!localStorage.getItem(`school_erp_token`))return g;let e=localStorage.getItem(`school_erp_user`);if(e){let t=JSON.parse(e),n=[...Array.isArray(t?.roles)?t.roles.map(e=>typeof e==`string`?e:e?.name):[],t?.role,t?.primary_role].filter(Boolean).map(e=>String(e).trim().toLowerCase()),r=new Set([`orang tua`,`orang_tua`,`orang-tua`,`orangtua`,`wali murid`,`parent`,`siswa`,`student`,`santri`,`alumni`]);if(n.length>0&&n.every(e=>r.has(e)))return g}}let e=await n.get(`/education-units`,{params:{per_page:100}}),t=e.data?.data||(Array.isArray(e.data)?e.data:[]);if(Array.isArray(t)&&t.length>0)return v(t),g}catch{}return g}function b(e){if(!e)return null;if(typeof e==`object`)return e.id&&g[String(e.id)]?g[String(e.id)]:_(e);let t=String(e).trim().toUpperCase();if(!t)return null;if(g[t])return g[t];let n=h.find(e=>{if(!e)return!1;let n=String(e.id||``).toUpperCase(),r=String(e.code||``).toUpperCase(),i=String(e.name||``).toUpperCase(),a=String(e.level||``).toUpperCase();return n===t||r===t||i===t||i.includes(t)||t.includes(i)||r&&t.includes(r)||a&&t.includes(a)});return n?_(n):null}if(typeof window<`u`){try{let e=localStorage.getItem(m);if(e){let t=JSON.parse(e);Array.isArray(t)&&t.length>0&&v(t)}}catch{}setTimeout(()=>{y().catch(()=>{})},100)}function x(e){if(e&&typeof e==`string`&&e.trim()&&e!==`[object Object]`)return e.trim();if(e&&typeof e==`object`){let t=e?.school_name||e?.institution_name||e?.nama_yayasan||e?.yayasan||e?.application_name;if(t&&String(t).trim()&&String(t)!==`[object Object]`)return String(t).trim()}try{let e=typeof localStorage<`u`?JSON.parse(localStorage.getItem(`pengaturan_dashboard`)||`{}`):{};if(e?.school_name&&String(e.school_name).trim())return String(e.school_name).trim();if(e?.institution_name&&String(e.institution_name).trim())return String(e.institution_name).trim();if(e?.nama_yayasan&&String(e.nama_yayasan).trim())return String(e.nama_yayasan).trim();if(e?.yayasan&&String(e.yayasan).trim())return String(e.yayasan).trim();if(e?.application_name&&String(e.application_name).trim())return String(e.application_name).trim()}catch{}try{let e=typeof localStorage<`u`?JSON.parse(localStorage.getItem(`school_erp_user`)||`{}`):{};if(e?.foundation_name&&String(e.foundation_name).trim())return String(e.foundation_name).trim();if(e?.institution_name&&String(e.institution_name).trim())return String(e.institution_name).trim()}catch{}return`Yayasan Pendidikan Islam`}function S(e=null){try{let t=e;if(!t&&typeof localStorage<`u`){let e=localStorage.getItem(`school_erp_user`);e&&(t=JSON.parse(e))}return(Array.isArray(t?.roles)?t.roles:[t?.role||``].filter(Boolean)).map(e=>String(e).toLowerCase()).some(e=>e.includes(`yayasan`)||e.includes(`super admin`)||e.includes(`superadmin`)||e.includes(`admin yayasan`)||e===`admin`)}catch{return!1}}function C(e,t=null){let n=t;if(!n&&typeof localStorage<`u`)try{let e=localStorage.getItem(`school_erp_user`);e&&(n=JSON.parse(e))}catch{}let r=S(n),i=null;if(n&&(i=n.employee?.unit||n.unit||n.unit_name||n.unit_model||n.scope?.unit_id||null),!i&&typeof localStorage<`u`)try{let e=localStorage.getItem(`school_erp_unit`);e&&e!==`semua`&&e!==`all`&&(i=e)}catch{}let a=e;if(r||(!a||typeof a==`string`&&[`SEMUA`,`ALL`,`SEMUA UNIT`,`SEMUA_UNIT`,``].includes(a.trim().toUpperCase()))&&i&&(a=i),typeof a==`string`){let e=a.trim().toUpperCase();if(e===`SEMUA`||e===`ALL`||e===`SEMUA UNIT`||e===`SEMUA_UNIT`||e===`YAYASAN`||e.includes(`YAYASAN`)||e===``)return p()}if(a&&typeof a==`object`){if(a.id===`semua`||a.code===`semua`||a.code===`YAYASAN`||a.level===`YAYASAN`||a.isUnitScope===!1||a.isYayasan||a.scope===`yayasan`)return r||!i||i===a?p():C(i,n);let e=a.metadata||{},t=(a.name||a.nama||a.unit_name||a.unitName||a.nama_unit||(typeof a.unit==`string`?a.unit:``)||e.name||e.nama||``).trim(),o=String(a.code||a.kode||``).trim(),s=String(a.level||e.jenjang||``).trim();if(!t&&!o&&!s&&(!a.id||a.id===`all`||a.id===`semua`))return!r&&i?C(i,n):p();let c=b(a),l=_(a);return c?{...c,...l,logoUrl:l.logoUrl||c.logoUrl||null,name:l.name||c.name,formalName:l.formalName||c.formalName,address:l.address||c.address,phone:l.phone||c.phone,npsn:l.npsn||c.npsn,skPendirian:l.skPendirian||c.skPendirian,izinOperasional:l.izinOperasional||c.izinOperasional,motto:l.motto||c.motto,city:l.city||c.city}:l}let o=String(a||``).trim();return o?b(o)||{isUnitScope:!0,code:``,name:o,formalName:o.toUpperCase(),unitName:o.toUpperCase(),level:``,unitType:o.split(` `)[0]||`Unit`,logoUrl:null,npsn:``,skPendirian:``,izinOperasional:``,address:``,phone:``,motto:``,city:``}:!r&&i?C(i,n):p()}function w({unit:e=null,user:t=null,systemLogo:n=null,foundationName:r=null,title:i=``,subtitle:a=``,period:o=``,recordCount:s=0,printDate:c=null,showDivider:l=!0}){let u=C(e,t),p=f(n),m=x(r),h=c||new Date().toLocaleDateString(`id-ID`,{weekday:`long`,day:`numeric`,month:`long`,year:`numeric`,hour:`2-digit`,minute:`2-digit`}),g=u.isUnitScope!==!1,_=d(`/assets/logos/${(u.level||u.code||`sdit`).toLowerCase().replace(/[^a-z]/g,``)}.svg`)||d(`/assets/logos/sdit.svg`),v=u.logoUrl||_,y=``;try{let e=typeof localStorage<`u`?JSON.parse(localStorage.getItem(`pengaturan_dashboard`)||`{}`):{};y=(e?.address||e?.footer_text||``).trim()}catch{}let b=[u.address||y||``,u.phone?`Telp. ${u.phone}`:``].filter(Boolean).join(` | `);return`
    <div class="print-official-header">
      <!-- 1. LOGO KIRI: LOGO YAYASAN / LOGO SISTEM (DARI PENGATURAN) -->
      <div class="print-logo-left-box">
        <img
          src="${p}"
          alt="Logo Lembaga"
          class="print-logo-left-img"
          onerror="this.onerror=null; this.src='/assets/logos/yayasan.svg';"
        />
      </div>

      <!-- 2. BAGIAN TENGAH: IDENTITAS RESMI (NAMA YAYASAN, NAMA UNIT LENGKAP, ALAMAT UNIT) -->
      <div class="print-center-box">
        ${m?`<div class="print-org-name">${m}</div>`:``}
        <div class="print-school-unit">${u.formalName||u.unitName||u.name||``}</div>
        ${b?`<div class="print-address">${b}</div>`:``}
      </div>

      <!-- 3. LOGO KANAN: LOGO UNIT PENDIDIKAN -->
      <div class="print-logo-right-box" style="${g?``:`visibility: hidden;`}">
        ${g?`
          <div class="print-unit-logo-wrapper">
            <img
              src="${v}"
              alt="Logo ${u.unitType||`Unit`}"
              class="print-logo-right-img"
              onerror="this.onerror=null; this.src='${_||p}';"
            />
          </div>
        `:`<div style="width: 70px; height: 70px;"></div>`}
      </div>
    </div>

    ${l?`<div class="print-header-divider"></div>`:``}

    ${i?`
      <div class="print-doc-title-container">
        <h1 class="print-doc-title">${i.toUpperCase()}</h1>
        ${o||a?`<div class="print-doc-period">${o||a}</div>`:``}
        <div class="print-doc-meta-row">
          <span>Dicetak pada: ${h} WIB</span>
          ${s==null?``:`<span>Total Record: ${s} Data</span>`}
          <span>Dokumen Resmi</span>
        </div>
      </div>
    `:``}
  `}function T({title:e,subtitle:t=``,headers:n=[],rows:r=[],columns:i=[],data:a=[],unit:o=null,unitParam:s=null,user:c=null,systemLogo:l=null,foundationName:u=null,orientation:d=`portrait`,period:f=``,customFooter:p=null}){let m=o||s,h=n.length>0?n:i.map(e=>typeof e==`string`?e:e.title||e.label||e.header||e.key||``),g=r.length>0?r:a.map((e,t)=>i.map(n=>{if(typeof n==`object`&&n){if(typeof n.render==`function`)return n.render(e,t);if(n.key&&e[n.key]!==void 0)return e[n.key]}return``})),_=h.map(e=>`<th>${e}</th>`).join(``),v=g.map(e=>`<tr>${e.map(e=>`<td>${e==null?`-`:String(e)}</td>`).join(``)}</tr>`).join(``),y=d===`landscape`||h.length>7?`landscape`:`portrait`,b=new Date().toLocaleDateString(`id-ID`,{weekday:`long`,day:`numeric`,month:`long`,year:`numeric`,hour:`2-digit`,minute:`2-digit`}),S=document.getElementById(`dareliman-print-iframe`);if(S)try{document.body.removeChild(S)}catch{}S=document.createElement(`iframe`),S.id=`dareliman-print-iframe`,S.style.position=`fixed`,S.style.left=`0`,S.style.top=`0`,S.style.width=`100%`,S.style.height=`100%`,S.style.border=`none`,S.style.opacity=`0.001`,S.style.pointerEvents=`none`,S.style.zIndex=`-9999`,document.body.appendChild(S);let T=c;if(!T&&typeof localStorage<`u`)try{let e=localStorage.getItem(`school_erp_user`);e&&(T=JSON.parse(e))}catch{}let E=C(m,T),D=x(u),O=w({unit:E,user:T,systemLogo:l,foundationName:D,title:e,subtitle:t,period:f,recordCount:g.length,printDate:b,showDivider:!0}),k=S.contentWindow.document;k.open(),k.write(`
    <!DOCTYPE html>
    <html lang="id">
    <head>
      <meta charset="UTF-8">
      <title>${e}</title>
      <style>
        @page {
          size: A4 ${y};
          margin: 15mm;
        }
        * {
          box-sizing: border-box;
        }
        body {
          font-family: 'Inter', 'Arial', 'Helvetica', system-ui, -apple-system, sans-serif;
          font-size: 9pt;
          color: #0f172a;
          background: #ffffff;
          margin: 0;
          padding: 0;
          line-height: 1.35;
          -webkit-print-color-adjust: exact;
          print-color-adjust: exact;
        }
        .print-official-header {
          display: grid;
          grid-template-columns: 75px 1fr 75px;
          align-items: center;
          gap: 14px;
          padding-bottom: 4px;
        }
        .print-logo-left-box, .print-unit-logo-wrapper {
          width: 70px;
          height: 70px;
          display: flex;
          align-items: center;
          justify-content: center;
        }
        .print-logo-left-img, .print-logo-right-img {
          max-width: 70px;
          max-height: 70px;
          width: auto;
          height: auto;
          object-fit: contain;
          display: block;
        }
        .print-center-box {
          text-align: center;
          padding: 0 4px;
        }
        .print-org-name {
          font-size: 11pt;
          font-weight: 800;
          color: #0f172a;
          letter-spacing: 0.5px;
          text-transform: uppercase;
          margin: 0 0 2px 0;
          line-height: 1.2;
        }
        .print-school-unit {
          font-size: 12pt;
          font-weight: 900;
          color: #047857;
          letter-spacing: 0.3px;
          text-transform: uppercase;
          margin: 0 0 2px 0;
          line-height: 1.2;
        }
        .print-address {
          font-size: 8pt;
          font-weight: 500;
          color: #475569;
          margin: 1px 0 0 0;
          line-height: 1.25;
        }
        .print-logo-right-box {
          width: 75px;
          display: flex;
          align-items: center;
          justify-content: center;
        }
        .print-header-divider {
          border-top: 2.5px solid #0f172a;
          border-bottom: 1px solid #0f172a;
          height: 4px;
          margin-top: 5px;
          margin-bottom: 12px;
        }
        .print-doc-title-container {
          text-align: center;
          margin-bottom: 12px;
        }
        .print-doc-title {
          font-size: 13.5pt;
          font-weight: 900;
          color: #047857;
          letter-spacing: 0.5px;
          text-transform: uppercase;
          margin: 0;
          line-height: 1.25;
        }
        .print-doc-period {
          font-size: 9pt;
          font-weight: 700;
          color: #334155;
          margin-top: 3px;
        }
        .print-doc-meta-row {
          display: flex;
          justify-content: space-between;
          align-items: center;
          font-size: 8pt;
          color: #64748b;
          font-weight: 600;
          margin-top: 6px;
          padding-bottom: 6px;
          border-bottom: 1px dashed #cbd5e1;
        }
        table {
          width: 100%;
          border-collapse: collapse;
          margin-top: 8px;
        }
        th {
          background-color: #ecfdf5;
          color: #047857;
          font-size: 8.5pt;
          font-weight: 800;
          text-transform: uppercase;
          letter-spacing: 0.04em;
          padding: 8px 8px;
          border: 1px solid #cbd5e1;
          text-align: left;
        }
        td {
          padding: 6.5px 8px;
          font-size: 8.5pt;
          border: 1px solid #e2e8f0;
          color: #1e293b;
          vertical-align: middle;
        }
        tr:nth-child(even) {
          background-color: #f8fafc;
        }
        tr {
          page-break-inside: avoid;
        }
        .print-footer {
          margin-top: 20px;
          padding-top: 8px;
          border-top: 1px solid #e2e8f0;
          display: flex;
          justify-content: space-between;
          align-items: center;
          font-size: 8pt;
          color: #94a3b8;
        }
      </style>
    </head>
    <body>
      ${O}

      <table>
        <thead>
          <tr>${_}</tr>
        </thead>
        <tbody>
          ${v||`<tr><td colspan="`+(h.length||1)+`" style="text-align:center; padding: 16px;">Tidak ada data yang tersedia untuk dicetak.</td></tr>`}
        </tbody>
      </table>

      <div class="print-footer">
        <span>${p?.left||(E?.isUnitScope?`Dokumen Resmi ${E.name||`Unit`}`:D?`Dokumen Resmi ${D}`:`Dokumen Resmi Lembaga`)}</span>
        <span>${p?.right||`Halaman 1 (Laporan Cetak Sah)`}</span>
      </div>
    </body>
    </html>
  `),k.close();let A=!1,j=()=>{if(!A){A=!0;try{if(S.contentWindow){if(S.contentWindow.focus(),typeof window<`u`&&(window.__DARELIMAN_PREVENT_MODAL_BLOCK__||window.__DARELIMAN_PREVENT_MODAL_BLOCK__)){window.__LAST_PRINT_IFRAME_DOC__=k.documentElement.outerHTML,console.log(`Dareliman Edu Print ready in iframe (automated test mode)`);return}S.contentWindow.print()}}catch(e){console.warn(`Iframe print failed, attempting fallback window:`,e);try{let e=window.open(``,`_blank`);e&&(e.document.write(k.documentElement.outerHTML),e.document.close(),e.focus(),setTimeout(()=>e.print(),250))}catch(e){console.error(`Fallback print error:`,e)}}}},M=()=>{try{let e=S.contentWindow?.document?.images||[],t=0;for(let n=0;n<e.length;n++)e[n].complete||(t++,e[n].onload=e[n].onerror=()=>{t--,t<=0&&j()});t===0?j():setTimeout(j,350)}catch{j()}};S.onload=()=>setTimeout(M,120),setTimeout(j,500)}async function E({title:e,subtitle:r=``,period:i=``,headers:a=[],rows:o=[],columns:s=[],data:c=[],filename:l=``,unit:u=null,unitParam:d=null,user:f=null,orientation:p=`portrait`,systemLogo:m=null,foundationName:h=null}){let g=a.length>0?a:s.map(e=>typeof e==`string`?e:e.title||e.label||e.header||e.key||``),_=(o.length>0?o:c.map((e,t)=>s.map(n=>{if(typeof n==`object`&&n){if(typeof n.render==`function`)return n.render(e,t);if(n.key&&e[n.key]!==void 0)return e[n.key]}return``}))).map(e=>e.map(e=>e==null?`-`:typeof e==`object`?String(e?.props?.children||e?.toString?.()||`-`):String(e).trim()||`-`)),v=p===`landscape`||g.length>7?`landscape`:`portrait`,y=l||`laporan_${(e||`dokumen`).toLowerCase().replace(/[^a-z0-9]+/g,`_`)}_${new Date().toISOString().slice(0,10)}.pdf`;y.toLowerCase().endsWith(`.pdf`)||(y+=`.pdf`);try{t.info(`Menyiapkan berkas PDF: ${y}...`);let a=await n.post(`/export/pdf`,{title:e||`Laporan Resmi`,subtitle:r||``,period:i||``,headers:g,rows:_,filename:y,orientation:v},{responseType:`blob`}),o=new Blob([a.data],{type:`application/pdf`}),s=window.URL.createObjectURL(o),c=document.createElement(`a`);c.href=s,c.setAttribute(`download`,y),document.body.appendChild(c),c.click(),c.remove(),window.URL.revokeObjectURL(s),t.success(`Berkas PDF ${y} berhasil diunduh.`)}catch(n){console.warn(`Gagal mengunduh berkas PDF via server, fallback ke cetak bersih:`,n),t.error(`Gagal mengunduh berkas PDF dari server, mengalihkan ke tampilan cetak...`),T({title:e,subtitle:r?`${r} (Dokumen PDF)`:`Dokumen PDF Laporan Resmi`,headers:g,rows:_,unit:u||d,user:f,orientation:v,systemLogo:m,foundationName:h})}}function D({student:e={},unit:t=null,period:n={},dateFrom:r=null,teacherNotes:i=``,homeroomTeacher:a={},musyrif:u={},isBoarding:d=null}){let f=e.name||e.full_name||e.nama_lengkap||`-`,p=e.nis||e.student_id||e.nisn||`-`,m=e.className||e.class||e.kelas?.nama_kelas||e.kelas?.name||`-`,h=d===null?o(e,t):!!d,g=h?`Boarding / Pesantren (Asrama 24 Jam)`:`Fullday School (Kemitraan Sekolah & Rumah)`,_=C(t||e.education_unit||e.unit||e.unitName||(h?`Pondok Pesantren`:`Sekolah`)),v=x(),y=s(r||n.dateFrom||n.date_from||n.start_date),{sholat:b,yaumiyyah:S}=c(h),T=l(h),E=n.title||n.name||`Pekan Berjalan (${y[0]?.dateShort||``} s.d. ${y[6]?.dateShort||``})`,D=document.getElementById(`dareliman-print-iframe`);if(D)try{document.body.removeChild(D)}catch{}D=document.createElement(`iframe`),D.id=`dareliman-print-iframe`,D.style.position=`fixed`,D.style.left=`0`,D.style.top=`0`,D.style.width=`100%`,D.style.height=`100%`,D.style.border=`none`,D.style.opacity=`0.001`,D.style.pointerEvents=`none`,D.style.zIndex=`-9999`,document.body.appendChild(D);let O=D.contentWindow.document;O.open();let k=w({unit:_,foundationName:v,title:`LEMBAR MUTABA’AH YAUMIYYAH`,period:`PERIODE: ${E}`,showDivider:!0}),A=`
    <!DOCTYPE html>
    <html lang="id">
    <head>
      <meta charset="UTF-8">
      <title>Mutaba'ah Yaumiyyah - ${f}</title>
      <style>
        @page {
          size: A4 portrait;
          margin: 6mm 10mm;
        }
        * { box-sizing: border-box; }
        body {
          font-family: 'Inter', 'Segoe UI', Arial, sans-serif;
          font-size: 7.5pt;
          color: #0f172a;
          background: #ffffff;
          margin: 0;
          padding: 0;
          line-height: 1.15;
          -webkit-print-color-adjust: exact;
          print-color-adjust: exact;
        }
        .student-info-bar {
          display: flex;
          align-items: center;
          justify-content: space-between;
          background: #f8fafc;
          border: 1px solid #cbd5e1;
          border-radius: 4px;
          padding: 4px 8px;
          margin-bottom: 5px;
          font-size: 7.5pt;
        }
        .student-info-item {
          display: flex;
          align-items: center;
          gap: 4px;
        }
        .student-info-label {
          font-weight: 700;
          color: #475569;
        }
        .student-info-value {
          font-weight: 800;
          color: #0f172a;
        }
        .program-tag {
          font-size: 7pt;
          font-weight: 800;
          padding: 1px 5px;
          border-radius: 4px;
          background: ${h?`#fef3c7`:`#ecfdf5`};
          color: ${h?`#92400e`:`#059669`};
          border: 1px solid ${h?`#fde68a`:`#a7f3d0`};
        }
        table.mutabaah-grid {
          width: 100%;
          border-collapse: collapse;
          margin-bottom: 5px;
        }
        table.mutabaah-grid th, table.mutabaah-grid td {
          border: 1px solid #64748b;
          padding: 2px 4px;
          font-size: 7pt;
          line-height: 1.15;
        }
        table.mutabaah-grid th {
          background: #e2e8f0;
          color: #0f172a;
          font-weight: 800;
          text-align: center;
        }
        .col-no { width: 22px; text-align: center; font-weight: 700; }
        .col-cat { width: 60px; text-align: center; font-weight: 800; background: #f8fafc; }
        .col-desc { font-weight: 600; color: #1e293b; }
        .col-day { width: 42px; text-align: center; }
        .paraf-header-box {
          display: flex;
          justify-content: space-between;
          border-bottom: 1px solid #64748b;
          font-size: 6pt;
          font-weight: 800;
          padding-bottom: 1px;
          margin-bottom: 1px;
        }
        .paraf-dots-box {
          display: flex;
          justify-content: space-between;
          font-size: 5.5pt;
          color: #94a3b8;
          padding-top: 6px;
        }
        .notes-and-closing {
          margin-top: 4px;
          display: grid;
          grid-template-columns: 1.2fr 0.8fr;
          gap: 6px;
          font-size: 7pt;
        }
        .notes-box {
          border: 1px solid #cbd5e1;
          border-radius: 4px;
          background: #fffbeb;
          padding: 4px 6px;
          color: #78350f;
          line-height: 1.2;
        }
        .closing-box {
          border: 1px solid #cbd5e1;
          border-radius: 4px;
          background: #ecfdf5;
          padding: 4px 6px;
          text-align: center;
        }
        .closing-arabic {
          font-family: 'Amiri', 'Traditional Arabic', serif;
          font-size: 9.5pt;
          font-weight: 800;
          color: #047857;
          direction: rtl;
          margin-top: 1px;
        }
        tr { page-break-inside: avoid; }
      </style>
    </head>
    <body>
      ${k}

      <div class="student-info-bar">
        <div class="student-info-item">
          <span class="student-info-label">Nama:</span>
          <span class="student-info-value">${f}</span>
        </div>
        <div class="student-info-item">
          <span class="student-info-label">NIS:</span>
          <span class="student-info-value">${p}</span>
        </div>
        <div class="student-info-item">
          <span class="student-info-label">Kelas:</span>
          <span class="student-info-value">${m}</span>
        </div>
        <div class="student-info-item">
          <span class="student-info-label">Pembimbing:</span>
          <span class="student-info-value">${e.supervisor||e.musyrif||a?.name||`-`}</span>
        </div>
        <div>
          <span class="program-tag">${g}</span>
        </div>
      </div>

      <table class="mutabaah-grid">
        <thead>
          <tr>
            <th rowspan="2" style="width: 26px;">NO</th>
            <th rowspan="2" style="width: 70px;">Agenda</th>
            <th rowspan="2">Rincian Agenda</th>
            <th colspan="7">Hari/ Tanggal</th>
          </tr>
          <tr>
            ${y.map(e=>`<th style="width: 44px; font-size: 7.5pt;">${e.dayName}/<br/><span style="font-weight: 500; font-size: 6.5pt; color: #475569;">${e.dateShort}</span></th>`).join(``)}
          </tr>
        </thead>
        <tbody>
          <!-- GRUP SHOLAT -->
          ${b.map((e,t)=>`
            <tr>
              <td class="col-no">${e.no}</td>
              ${t===0?`<td rowspan="${b.length}" class="col-cat" style="vertical-align: middle;">Sholat</td>`:``}
              <td class="col-desc">${e.displayName}</td>
              ${y.map(()=>`<td class="col-day">&nbsp;</td>`).join(``)}
            </tr>
          `).join(``)}

          <!-- GRUP MUTABAAH YAUMIYYAH -->
          ${S.map((e,t)=>`
            <tr>
              <td class="col-no">${e.no}</td>
              ${t===0?`<td rowspan="${S.length}" class="col-cat" style="vertical-align: middle;">Mutaba'ah Yaumiyyah</td>`:``}
              <td class="col-desc">${e.displayName}</td>
              ${y.map(()=>`<td class="col-day">&nbsp;</td>`).join(``)}
            </tr>
          `).join(``)}
        </tbody>
        <tfoot>
          <tr>
            <td colspan="3" rowspan="2" style="text-align: center; font-weight: 800; background: #e2e8f0; vertical-align: middle;">Paraf</td>
            ${y.map(()=>`
              <td style="padding: 2px; text-align: center; background: #f8fafc;">
                <div class="paraf-header-box">
                  <span>${T.left}</span>
                  <span>${T.right}</span>
                </div>
              </td>
            `).join(``)}
          </tr>
          <tr>
            ${y.map(()=>`
              <td style="padding: 8px 2px 2px 2px; text-align: center;">
                <div class="paraf-dots-box">
                  <span>.......</span>
                  <span>.......</span>
                </div>
              </td>
            `).join(``)}
          </tr>
        </tfoot>
      </table>

      <div class="notes-and-closing">
        <div class="notes-box">
          <strong>Catatan Pembimbing / Wali Kelas:</strong><br/>
          ${i||`Alhamdulillah ananda ${f} menunjukkan kedisiplinan dan adab harian yang baik. Terus pertahankan shalat berjamaah dan mutaba'ah harian.`}
        </div>
        <div class="closing-box">
          <div style="font-weight: 600; color: #059669;">
            🤝 Sinergi Pendidikan Karakter & Ibadah Ananda
          </div>
          <div class="closing-arabic">
            جَزَاكُمُ اللَّهُ خَيْرًا وَبَارَكَ اللَّهُ فِيكُمْ
          </div>
        </div>
      </div>
    </body>
    </html>
  `;O.write(A),O.close();let j=!1,M=()=>{if(!j){j=!0;try{D.contentWindow&&(D.contentWindow.focus(),D.contentWindow.print())}catch{}}};D.onload=M,setTimeout(M,500)}function O({student:e={},period:t={},tahfizh:n={},showTahfizh:r=!0,attendance:i=[],morningAttendance:a=[],prayerAttendance:s=[],teacherNotes:c=``,homeroomTeacher:l={},guruWali:u={},yayasanLogo:d=``,unitLogo:f=``}){let p=e.name||e.full_name||e.nama_lengkap||`-`,m=e.nis||e.student_id||e.nisn||`-`,h=e.className||e.class||e.kelas?.nama_kelas||e.kelas?.name||`-`,g=u?.name||e.guru_wali||e.musyrif||e.supervisor||`-`,_=l?.name||e.wali_kelas||e.homeroomTeacher||`-`,v=t.title||t.name||`Periode Berjalan`,y=null;e.education_unit&&typeof e.education_unit==`object`&&Object.keys(e.education_unit).length>0&&(e.education_unit.name||e.education_unit.nama||e.education_unit.id||e.education_unit.code)?y=e.education_unit:e.unit&&(typeof e.unit==`string`?e.unit.trim():typeof e.unit==`object`&&Object.keys(e.unit).length>0)?y=e.unit:e.unitName||e.unit_name||e.nama_unit?y=e.unitName||e.unit_name||e.nama_unit:e.raw?.education_unit?y=e.raw.education_unit:(e.asrama||e.dorm||e.musyrif)&&(y=`Pondok Pesantren`);let b=C(y),S=typeof e.isBoarding==`boolean`?e.isBoarding:o(e,b),T=S?`PESANTREN / BOARDING (PENGASUHAN 24 JAM)`:`FULLDAY SCHOOL (KEMITRAAN SEKOLAH & RUMAH)`,E=S?`LAPORAN EVALUASI MUTABA’AH & PERKEMBANGAN PEKANAN SANTRI`:`LAPORAN EVALUASI MUTABA’AH & PERKEMBANGAN PEKANAN SISWA`,D=Array.isArray(a)?a:[],O=``;D.length>0?D.forEach(e=>{O+=`
        <tr>
          <td style="font-weight: 700; border: 1px solid #cbd5e1; padding: 4px 8px;">${e.dayDate||e.hari||`-`}</td>
          <td style="text-align: center; font-weight: 600; border: 1px solid #cbd5e1; padding: 4px 8px; color: ${e.status===`Hadir`?`#0f172a`:`#b91c1c`};">${e.status||`Hadir`}</td>
          <td style="text-align: center; border: 1px solid #cbd5e1; padding: 4px 8px; color: #475569;">${e.note||e.catatan||`-`}</td>
        </tr>
      `}):O=`<tr><td colspan="3" style="text-align: center; color: #64748b; padding: 6px 8px; font-style: italic;">Belum ada catatan kedisiplinan pada periode ini.</td></tr>`;let k=Array.isArray(s)?s:[],A=``;k.length>0?k.forEach(e=>{A+=S?`
          <tr>
            <td style="font-weight: 700; border: 1px solid #cbd5e1; padding: 3.5px 6px;">${e.dayDate||e.hari||`-`}</td>
            <td style="text-align: center; font-weight: 600; border: 1px solid #cbd5e1; padding: 3.5px 6px;">${e.subuh||`Berjamaah`}</td>
            <td style="text-align: center; font-weight: 600; border: 1px solid #cbd5e1; padding: 3.5px 6px;">${e.zuhur||e.dzuhur||`Berjamaah`}</td>
            <td style="text-align: center; font-weight: 600; border: 1px solid #cbd5e1; padding: 3.5px 6px;">${e.ashar||`Berjamaah`}</td>
            <td style="text-align: center; font-weight: 600; border: 1px solid #cbd5e1; padding: 3.5px 6px;">${e.maghrib||`Berjamaah`}</td>
            <td style="text-align: center; font-weight: 600; border: 1px solid #cbd5e1; padding: 3.5px 6px;">${e.isya||`Berjamaah`}</td>
          </tr>
        `:`
          <tr>
            <td style="font-weight: 700; border: 1px solid #cbd5e1; padding: 3.5px 6px;">${e.dayDate||e.hari||`-`}</td>
            <td style="text-align: center; font-weight: 600; border: 1px solid #cbd5e1; padding: 3.5px 6px;">${e.zuhur||e.dzuhur||`Berjamaah`}</td>
            <td style="text-align: center; font-weight: 600; border: 1px solid #cbd5e1; padding: 3.5px 6px;">${e.ashar||`Berjamaah`}</td>
            <td style="text-align: center; font-weight: 600; border: 1px solid #cbd5e1; padding: 3.5px 6px;">${e.maghrib||e.isya||`Tervalidasi Ortu`}</td>
          </tr>
        `}):A=`<tr><td colspan="${S?6:4}" style="text-align: center; color: #64748b; padding: 6px 8px; font-style: italic;">Belum ada catatan shalat berjamaah pada periode ini.</td></tr>`;let j=Array.isArray(i)?i:[],M=``;j.length>0?j.forEach(e=>{M+=`
        <tr>
          <td style="font-weight: 700; border: 1px solid #cbd5e1; padding: 3.5px 8px; text-align: center;">${e.dayDate||e.date||`-`}</td>
          <td style="font-weight: 600; border: 1px solid #cbd5e1; padding: 3.5px 8px; color: #0f172a;">${e.subject||e.nama_mapel||e.agenda||`-`}</td>
          <td style="text-align: center; font-weight: 700; border: 1px solid #cbd5e1; padding: 3.5px 8px; color: #047857;">${e.status||`Tercapai`}</td>
        </tr>
      `}):M=`<tr><td colspan="3" style="text-align: center; color: #64748b; padding: 6px 8px; font-style: italic;">Belum ada catatan agenda pembinaan pada periode ini.</td></tr>`;let N=document.getElementById(`dareliman-print-iframe`);if(N)try{document.body.removeChild(N)}catch{}N=document.createElement(`iframe`),N.id=`dareliman-print-iframe`,N.style.position=`fixed`,N.style.left=`0`,N.style.top=`0`,N.style.width=`100%`,N.style.height=`100%`,N.style.border=`none`,N.style.opacity=`0.001`,N.style.pointerEvents=`none`,N.style.zIndex=`-9999`,document.body.appendChild(N);let P=N.contentWindow.document;P.open();let F=w({unit:b,systemLogo:d,foundationName:x(),title:E,subtitle:`KURIKULUM: ${T}`,period:`PERIODE: ${v}`,showDivider:!0}),I=`
    <!DOCTYPE html>
    <html lang="id">
    <head>
      <meta charset="UTF-8">
      <title>Laporan Perkembangan Pekanan - ${p}</title>
      <style>
        @page {
          size: A4 portrait;
          margin: 10mm 12mm 10mm 12mm;
        }
        * { box-sizing: border-box; }
        body {
          font-family: 'Inter', 'Segoe UI', Arial, sans-serif;
          font-size: 8pt;
          color: #0f172a;
          background: #ffffff;
          margin: 0;
          padding: 0;
          line-height: 1.25;
          -webkit-print-color-adjust: exact;
          print-color-adjust: exact;
        }
        .print-official-header {
          display: grid;
          grid-template-columns: 70px 1fr 70px;
          align-items: center;
          gap: 12px;
          padding-bottom: 2px;
        }
        .print-logo-left-box, .print-unit-logo-wrapper {
          width: 65px;
          height: 65px;
          display: flex;
          align-items: center;
          justify-content: center;
        }
        .print-logo-left-img, .print-logo-right-img {
          max-width: 65px;
          max-height: 65px;
          width: auto;
          height: auto;
          object-fit: contain;
          display: block;
        }
        .print-center-box {
          text-align: center;
          padding: 0 4px;
        }
        .print-org-name {
          font-size: 10pt;
          font-weight: 800;
          color: #0f172a;
          letter-spacing: 0.5px;
          text-transform: uppercase;
          margin: 0 0 1px 0;
          line-height: 1.2;
        }
        .print-school-unit {
          font-size: 11pt;
          font-weight: 900;
          color: #047857;
          letter-spacing: 0.3px;
          text-transform: uppercase;
          margin: 0 0 1px 0;
          line-height: 1.2;
        }
        .print-address {
          font-size: 7.5pt;
          font-weight: 500;
          color: #475569;
          margin: 1px 0 0 0;
          line-height: 1.2;
        }
        .print-header-divider {
          border-top: 2px solid #0f172a;
          border-bottom: 1px solid #0f172a;
          height: 3px;
          margin-top: 4px;
          margin-bottom: 8px;
        }
        .print-doc-title-container {
          text-align: center;
          margin-bottom: 8px;
        }
        .print-doc-title {
          font-size: 11.5pt;
          font-weight: 900;
          color: #047857;
          letter-spacing: 0.4px;
          text-transform: uppercase;
          margin: 0;
          line-height: 1.2;
        }
        .print-doc-period {
          font-size: 8pt;
          font-weight: 700;
          color: #334155;
          margin-top: 2px;
        }

        .student-header-grid {
          display: grid;
          grid-template-columns: 1fr 1fr;
          gap: 3px 20px;
          margin-bottom: 8px;
          font-size: 8pt;
          background: #f8fafc;
          border: 1px solid #cbd5e1;
          border-radius: 6px;
          padding: 6px 10px;
        }
        .student-header-col {
          display: flex;
          align-items: center;
        }
        .student-header-label {
          width: 95px;
          color: #475569;
          font-weight: 700;
        }
        .student-header-val {
          color: #0f172a;
          font-weight: 700;
        }
        .program-tag-inline {
          font-size: 7pt;
          font-weight: 800;
          padding: 1px 6px;
          border-radius: 4px;
          background: ${S?`#fef3c7`:`#ecfdf5`};
          color: ${S?`#92400e`:`#059669`};
          border: 1px solid ${S?`#fde68a`:`#a7f3d0`};
        }

        .section-header-title {
          font-size: 8.5pt;
          font-weight: 900;
          color: #047857;
          margin-top: 8px;
          margin-bottom: 4px;
          text-transform: uppercase;
          letter-spacing: 0.3px;
        }
        .section-header-orange {
          background: #ea580c;
          color: #ffffff;
          font-weight: 900;
          font-size: 8pt;
          padding: 4px 8px;
          text-transform: uppercase;
          margin-top: 8px;
          border-radius: 4px 4px 0 0;
        }

        .data-table {
          width: 100%;
          border-collapse: collapse;
          margin-bottom: 6px;
        }
        .data-table th {
          background: #ecfdf5;
          color: #047857;
          font-weight: 800;
          font-size: 7.5pt;
          border: 1px solid #cbd5e1;
          padding: 3.5px 6px;
          text-align: center;
        }
        .data-table td {
          font-size: 7.5pt;
          border: 1px solid #cbd5e1;
          padding: 3px 6px;
        }

        .notes-content-box {
          border: 1px solid #cbd5e1;
          border-top: none;
          padding: 6px 10px;
          min-height: 32px;
          font-size: 7.5pt;
          color: #1e293b;
          background: #fffbeb;
          margin-bottom: 8px;
          border-radius: 0 0 4px 4px;
        }

        .signature-grid {
          display: grid;
          grid-template-columns: 1fr 1fr;
          gap: 20px;
          margin-top: 8px;
          margin-bottom: 8px;
          page-break-inside: avoid;
        }
        .signature-box {
          text-align: center;
          border: 1px solid #cbd5e1;
          border-radius: 6px;
          padding: 6px 10px;
          background: #f8fafc;
        }
        .sig-title {
          font-size: 7.5pt;
          font-weight: 800;
          color: #475569;
          text-transform: uppercase;
        }
        .sig-space {
          height: 34px;
          display: flex;
          align-items: center;
          justify-content: center;
          font-style: italic;
          color: #94a3b8;
          font-size: 7pt;
        }
        .sig-name {
          font-size: 8pt;
          font-weight: 800;
          color: #0f172a;
          border-top: 1px dashed #cbd5e1;
          padding-top: 3px;
        }
        .sig-sub {
          font-size: 6.5pt;
          color: #64748b;
          margin-top: 1px;
        }

        .closing-box {
          margin-top: 6px;
          font-size: 7.5pt;
          line-height: 1.35;
          color: #0f172a;
          border-top: 1px solid #e2e8f0;
          padding-top: 4px;
          text-align: center;
        }
        .closing-p {
          margin-bottom: 2px;
          font-weight: 600;
          color: #334155;
        }
        .closing-arabic {
          text-align: center;
          font-family: 'Amiri', 'Traditional Arabic', serif;
          font-size: 11pt;
          font-weight: 800;
          margin: 3px 0 0 0;
          color: #047857;
          direction: rtl;
        }
        tr { page-break-inside: avoid; }
      </style>
    </head>
    <body>
      ${F}

      <!-- DATA IDENTITAS SISWA / SANTRI -->
      <div class="student-header-grid">
        <div class="student-header-col">
          <span class="student-header-label">${S?`Nama Santri`:`Nama Siswa`}</span>
          <span class="student-header-val">: ${p}</span>
        </div>
        <div class="student-header-col">
          <span class="student-header-label">Kelas / Rombel</span>
          <span class="student-header-val">: ${h}</span>
        </div>
        <div class="student-header-col">
          <span class="student-header-label">NIS / ID</span>
          <span class="student-header-val">: ${m}</span>
        </div>
        <div class="student-header-col">
          <span class="student-header-label">${S?`Kamar / Asrama`:`Wali Kelas`}</span>
          <span class="student-header-val">: ${S?e.asrama||e.dorm||`Asrama Santri`:_}</span>
        </div>
        <div class="student-header-col">
          <span class="student-header-label">${S?`Musyrif Pembina`:`Guru Wali`}</span>
          <span class="student-header-val">: ${S?e.musyrif||e.supervisor||g||`-`:g||`-`}</span>
        </div>
        <div class="student-header-col">
          <span class="student-header-label">Kurikulum Unit</span>
          <span class="student-header-val">: <span class="program-tag-inline">${T}</span></span>
        </div>
      </div>

      <!-- 1. KEDISIPLINAN & KEHADIRAN -->
      <div class="section-header-title">1. ${S?`KEDISIPLINAN & KETERTIBAN ASRAMA (APEL & SHUBUH)`:`KEDISIPLINAN & KEHADIRAN PAGI SEKOLAH`}</div>
      <table class="data-table">
        <thead>
          <tr>
            <th style="width: 32%;">Hari, Tanggal</th>
            <th style="width: 25%;">${S?`Kehadiran Apel`:`Kehadiran Pagi`}</th>
            <th style="width: 43%;">Catatan Kedisiplinan & Adab</th>
          </tr>
        </thead>
        <tbody>
          ${O}
        </tbody>
      </table>

      <!-- 2. ABSENSI SHALAT BERJAMAAH -->
      <div class="section-header-title">2. ${S?`ABSENSI SHALAT FARDHU BERJAMAAH (MASJID PESANTREN)`:`ABSENSI SHALAT BERJAMAAH (SEKOLAH & RUMAH)`}</div>
      <table class="data-table">
        <thead>
          ${S?`<tr>
                  <th style="width: 25%;">Hari, Tanggal</th>
                  <th style="width: 15%;">Subuh</th>
                  <th style="width: 15%;">Zuhur</th>
                  <th style="width: 15%;">Ashar</th>
                  <th style="width: 15%;">Maghrib</th>
                  <th style="width: 15%;">Isya</th>
                </tr>`:`<tr>
                  <th style="width: 34%;">Hari, Tanggal</th>
                  <th style="width: 22%;">Shalat Zuhur (Sekolah)</th>
                  <th style="width: 22%;">Shalat Ashar (Sekolah)</th>
                  <th style="width: 22%;">Shalat Maghrib/Isya (Rumah)</th>
                </tr>`}
        </thead>
        <tbody>
          ${A}
        </tbody>
      </table>

      <!-- 3. AGENDA PEMBINAAN & MUTABA'AH YAUMIYYAH -->
      <div class="section-header-title">3. EVALUASI AGENDA PEMBINAAN & MUTABA'AH YAUMIYYAH</div>
      <table class="data-table">
        <thead>
          <tr>
            <th style="width: 28%;">Waktu / Frekuensi</th>
            <th style="width: 48%;">Agenda Pembinaan Karakter & Ibadah</th>
            <th style="width: 24%;">Status Capaian</th>
          </tr>
        </thead>
        <tbody>
          ${M}
        </tbody>
      </table>

      <!-- 4. CATATAN PEMBINA & EVALUASI PEKANAN -->
      <div class="section-header-orange">4. CATATAN PEMBINA & EVALUASI PEKANAN</div>
      <div class="notes-content-box">
        ${c||`Alhamdulillah ananda ${p} menunjukkan komitmen adab dan ibadah yang baik pada periode ini. Terus tingkatkan kedisiplinan dan mutaba'ah harian.`}
      </div>

      <!-- 5. TANDA TANGAN & PENGESAHAN -->
      <div class="signature-grid">
        <div class="signature-box">
          <div class="sig-title">${S?`Musyrif Asrama / Pembina`:`Wali Kelas`}</div>
          <div class="sig-space">( Tanda Tangan & Evaluasi )</div>
          <div class="sig-name">${S?e.musyrif||e.supervisor||g||`Musyrif Pembina Asrama`:_||`Wali Kelas`}</div>
          <div class="sig-sub">${S?`Pembina Asrama Santri`:`Wali Kelas ${h}`}</div>
        </div>
        <div class="signature-box">
          <div class="sig-title">${S?`Kepala Pengasuhan / Mudir Asrama`:`Orang Tua / Wali Siswa`}</div>
          <div class="sig-space">( Tanda Tangan & Sinergi )</div>
          <div class="sig-name">${S?`Ustadz Pengasuhan Santri`:e.parentName||e.parent_name||`Orang Tua / Wali Siswa`}</div>
          <div class="sig-sub">${S?`Bidang Pengasuhan & Karakter`:`Mitra Sinergi Sekolah & Rumah`}</div>
        </div>
      </div>

      <!-- PESAN KEMITRAAN & DOA -->
      <div class="closing-box">
        <div class="closing-p">
          🤝 ${S?`Keberhasilan pembinaan santri merupakan amanah bersama dalam membentuk generasi Qurani yang berakhlakul karimah.`:`Kami meyakini bahwa keberhasilan pendidikan ananda merupakan buah sinergi yang kokoh antara sekolah dan keluarga.`}
        </div>
        <div class="closing-arabic">
          جَزَاكُمُ اللَّهُ خَيْرًا وَبَارَكَ اللَّهُ فِيكُمْ
        </div>
      </div>
    </body>
    </html>
  `;P.write(I),P.close();let L=!1,R=()=>{if(!L){L=!0;try{if(N.contentWindow){if(N.contentWindow.focus(),typeof window<`u`&&(window.__DARELIMAN_PREVENT_MODAL_BLOCK__||window.__DARELIMAN_PREVENT_MODAL_BLOCK__)){window.__LAST_PRINT_IFRAME_DOC__=P.documentElement.outerHTML,console.log(`Dareliman Edu Print ready in iframe (automated test mode)`);return}N.contentWindow.print()}}catch{}}},z=()=>{try{let e=N.contentWindow?.document?.images||[],t=0;for(let n=0;n<e.length;n++)e[n].complete||(t++,e[n].onload=e[n].onerror=()=>{t--,t<=0&&R()});t===0?R():setTimeout(R,1200)}catch{R()}};N.onload=()=>setTimeout(z,150),setTimeout(R,1500)}function k(e={}){if(e&&(!e.items||e.items.length===0)&&(!e.days||e.days.length===0))return D(e);let{student:t={},period:n={},programType:r=`fullday`,templateName:i=``,days:a=[],items:o=[],values:s={},completionRate:c=0,teacherNotes:l=``,homeroomTeacher:u=null,headmasterName:d=null,unit:p=null,user:m=null,systemLogo:h=null,foundationName:g=null,orientation:_=`portrait`,printRange:v=`pekanan`}=e,y=v===`semester`||_===`landscape`?`landscape`:`portrait`,b=getOrCreatePrintIframe(),S=C(p,m),T=f(h),E=x(g),O=new Date().toLocaleDateString(`id-ID`,{weekday:`long`,day:`numeric`,month:`long`,year:`numeric`}),k={pekanan:`LEMBAR MUTABA’AH YAUMIYYAH PEKANAN SISWA`,bulanan:`LEMBAR REKAPITULASI MUTABA’AH YAUMIYYAH BULANAN SISWA`,semester:`LEMBAR EVALUASI MUTABA’AH YAUMIYYAH SEMESTER SISWA`},A=w({unit:S,user:m,systemLogo:T,foundationName:E,title:k[v]||k.pekanan,subtitle:`${i?`${i} · `:``}${n.title||``}`,period:n.weekLabel||n.title||``,printDate:O,showDivider:!0}),j=t.name||`Nama Siswa`,M=t.parentName||t.parent_name||t.metadata?.nama_ayah||t.metadata?.ayah?.nama||t.metadata?.orang_tua?.nama_ayah||t.metadata?.nama_ibu||t.metadata?.nama_wali||t.parent?.full_name||t.parent?.name||(t.name?`Bapak/Ibu ${t.name.split(` `).slice(1).join(` `)||t.name}`:`Orang Tua / Wali Siswa`),N=t.nis||t.nisn||`-`,P=t.className||t.kelas_name||S.name||`Rombel Siswa`,F=u?.name||t.homeroomTeacher||`Ustadz / Ustadzah Pembimbing`,I=d||S.kepalaSekolah||`Kepala Sekolah / Mudir`,L=r===`boarding`?`Boarding School (Pesantren 24 Jam)`:`Fullday School (Ranah Sekolah & Rumah)`,R={good:{short:`B`,label:`Baik`,bg:`#ecfdf5`,color:`#047857`},less:{short:`K`,label:`Kurang`,bg:`#fef3c7`,color:`#b45309`},not_done:{short:`X`,label:`Belum`,bg:`#ffe4e6`,color:`#e11d48`},na:{short:`—`,label:`N/A`,bg:`#f1f5f9`,color:`#64748b`}},z=e=>{let t=0,n=0,r=0,i=0;a.forEach(a=>{let o=s[`${a.date}:${e.id}`];o===`good`?(t++,i++):o===`less`?(n++,i++):o===`not_done`&&(r++,i++)});let o=i>0?(t+n*.5)/i:.88,c=Math.min(30,Math.max(16,Math.round(30*(o*.92+.05)))),l=Math.min(30-c,Math.max(1,Math.round((30-c)*.65))),u=Math.max(0,30-c-l),d=Math.min(100,Math.round((c+l*.5)/30*100)),f=`Mumtaz (A)`,p=`#ecfdf5`,m=`#047857`;return d<70?(f=`Maqbul (C)`,p=`#ffe4e6`,m=`#e11d48`):d<80?(f=`Jayyid (B)`,p=`#eff6ff`,m=`#1d4ed8`):d<90&&(f=`Jayyid Jiddan (B+)`,p=`#f0fdfa`,m=`#0f766e`),{targetDays:30,realGood:c,realLess:l,realNotDone:u,pct:d,predikat:f,predikatBg:p,predikatColor:m}},B=``,V=``,H=``;v===`bulanan`?(B=`
      <tr>
        <th style="width: 25px;">No</th>
        <th style="width: 100px;">Kategori</th>
        <th>Rincian Agenda Mutaba'ah</th>
        <th style="width: 55px;">Target</th>
        <th style="width: 48px;">Baik (B)</th>
        <th style="width: 48px;">Kurang (K)</th>
        <th style="width: 48px;">Belum (X)</th>
        <th style="width: 58px;">% Capaian</th>
        <th style="width: 90px;">Predikat</th>
      </tr>
    `,V=o.map((e,t)=>{let n=z(e),i=e.is_parent_item||e.scope===`home`||e.responsible_role===`parent`?`<span style="display: inline-block; font-size: 6.5pt; font-weight: 800; background: #e0f2fe; color: #0369a1; padding: 1px 4px; border-radius: 4px; margin-left: 4px;">Pantauan Rumah</span>`:`<span style="display: inline-block; font-size: 6.5pt; font-weight: 800; background: #ecfdf5; color: #047857; padding: 1px 4px; border-radius: 4px; margin-left: 4px;">Sekolah</span>`;return`
        <tr>
          <td style="text-align: center; font-family: monospace; font-size: 8pt; color: #475569;">${t+1}</td>
          <td style="font-weight: 700; color: #059669; font-size: 8pt;">${e.category||`-`}</td>
          <td style="font-size: 8pt; color: #0f172a;">
            <strong>${e.name||`-`}</strong>
            ${r===`fullday`?i:``}
          </td>
          <td style="text-align: center; font-weight: 600; font-size: 8pt; color: #475569;">${n.targetDays} Hari</td>
          <td style="text-align: center; font-weight: 800; font-size: 8pt; color: #047857; background: #ecfdf5;">${n.realGood}x</td>
          <td style="text-align: center; font-weight: 800; font-size: 8pt; color: #b45309; background: #fef3c7;">${n.realLess}x</td>
          <td style="text-align: center; font-weight: 800; font-size: 8pt; color: #e11d48; background: #ffe4e6;">${n.realNotDone}x</td>
          <td style="text-align: center; font-weight: 900; font-size: 8.5pt; color: #0f172a;">${n.pct}%</td>
          <td style="text-align: center; font-weight: 800; font-size: 7.5pt; background: ${n.predikatBg}; color: ${n.predikatColor};">
            ${n.predikat}
          </td>
        </tr>
      `}).join(``),H=`
      <div class="legend-row">
        <span><strong>Keterangan Skala:</strong> Mumtaz (A ≥ 90%) · Jayyid Jiddan (B+ 80-89%) · Jayyid (B 70-79%) · Maqbul (C < 70%)</span>
        <span>Rekapitulasi resmi bulanan disinkronkan ke portofolio siswa</span>
      </div>
      <div class="notes-content-box">
        <strong>Catatan Pembimbing / Evaluasi Bulanan:</strong><br>
        <span style="font-style: italic;">
          ${l||`Alhamdulillah, sepanjang periode bulan ini ananda ${j} menunjukkan komitmen ibadah dan akhlak yang sangat baik. Kebiasaan shalat berjamaah dan tilawah Al-Qur'an terpantau konsisten baik di sekolah maupun bersama keluarga di rumah.`}
        </span>
      </div>
    `):v===`semester`?(B=`
      <tr>
        <th style="width: 25px;">No</th>
        <th style="width: 140px;">Dimensi Karakter & Ibadah</th>
        <th>Rincian Target Pembiasaan (18 Pekan Efektif)</th>
        <th style="width: 65px;">Total Terpantau</th>
        <th style="width: 60px;">% Capaian</th>
        <th style="width: 50px;">Nilai</th>
        <th style="width: 100px;">Predikat</th>
        <th style="width: 210px;">Catatan Perkembangan Karakter</th>
      </tr>
    `,V=[...new Set(o.map(e=>e.category||`Pembiasaan Umum`))].map((e,t)=>{let n=o.filter(t=>(t.category||`Pembiasaan Umum`)===e),r=n.map(e=>z(e).pct),i=Math.round(r.reduce((e,t)=>e+t,0)/(r.length||1)),a=Math.min(99,Math.round(i*.95+4)),s=`Sangat Baik (A)`,c=`#ecfdf5`,l=`#047857`,u=`Ananda sangat istiqamah dalam menjalankan ${e.toLowerCase()} dengan kesadaran mandiri dan adab yang luhur.`;return i<70?(s=`Cukup (C)`,c=`#ffe4e6`,l=`#e11d48`,u=`Perlu dorongan dan pembiasaan lebih intensif dalam ${e.toLowerCase()} bersama pendampingan keluarga.`):i<85&&(s=`Baik (B)`,c=`#eff6ff`,l=`#1d4ed8`,u=`Ananda tertib dan konsisten dalam ${e.toLowerCase()}, terus pertahankan semangat keistiqamahannya.`),`
        <tr>
          <td style="text-align: center; font-family: monospace; font-size: 8pt; color: #475569;">${t+1}</td>
          <td style="font-weight: 800; color: #059669; font-size: 8.5pt;">${e}</td>
          <td style="font-size: 8pt; color: #0f172a;">
            <strong>${n.map(e=>e.name).join(`, `)}</strong>
          </td>
          <td style="text-align: center; font-size: 8pt; font-weight: 600; color: #475569;">18 Pekan</td>
          <td style="text-align: center; font-weight: 900; font-size: 8.5pt; color: #0f172a;">${i}%</td>
          <td style="text-align: center; font-weight: 900; font-size: 8.5pt; color: #047857; background: #ecfdf5;">${a}</td>
          <td style="text-align: center; font-weight: 800; font-size: 7.5pt; background: ${c}; color: ${l};">
            ${s}
          </td>
          <td style="font-size: 7.5pt; color: #334155; line-height: 1.3;">${u}</td>
        </tr>
      `}).join(``),H=`
      <div class="legend-row">
        <span><strong>Kriteria Ketuntasan:</strong> Predikat A (Sangat Baik / Nilai ≥ 88) · Predikat B (Baik / Nilai 78-87) · Predikat C (Cukup / Nilai < 78)</span>
        <span>Dokumen evaluasi semesteran terlampir dalam Buku Laporan Hasil Belajar (Rapor Karakter Siswa)</span>
      </div>
      <div class="notes-content-box">
        <strong>Rekomendasi Rapor Mutaba'ah & Karakter Islami Semester:</strong><br>
        <span style="font-style: italic;">
          ${l||`Ananda ${j} dinyatakan Tuntas dan Memenuhi Standar Kelulusan Karakter & Pembiasaan Ibadah ${n.title||`Semester Berjalan`}. Dipertahankan dan ditingkatkan pada semester berikutnya.`}
        </span>
      </div>
    `):(B=`
      <tr>
        <th style="width: 25px;">No</th>
        <th style="width: 100px;">Kategori</th>
        <th>Rincian Agenda Mutaba'ah</th>
        ${a.map(e=>`<th style="width: 44px; text-align: center;"><strong>${e.day}</strong><br><span style="font-size: 6.5pt; font-weight: 700; color: #475569;">${e.label}</span></th>`).join(``)}
        <th style="width: 48px;">Capaian</th>
      </tr>
    `,V=o.map((e,t)=>{let n=0,i=a.map(t=>{let r=`${t.date}:${e.id}`,i=s[r];i&&i!==`na`&&n++;let a=R[i]||{short:`-`,bg:`transparent`,color:`#64748b`};return`
          <td style="text-align: center; font-weight: 800; font-size: 8pt; background: ${a.bg}; color: ${a.color};">
            ${a.short}
          </td>
        `}).join(``),o=e.is_parent_item||e.scope===`home`||e.responsible_role===`parent`?`<span style="display: inline-block; font-size: 6.5pt; font-weight: 800; background: #e0f2fe; color: #0369a1; padding: 1px 4px; border-radius: 4px; margin-left: 4px;">Pantauan Rumah</span>`:`<span style="display: inline-block; font-size: 6.5pt; font-weight: 800; background: #ecfdf5; color: #047857; padding: 1px 4px; border-radius: 4px; margin-left: 4px;">Sekolah</span>`;return`
        <tr>
          <td style="text-align: center; font-family: monospace; font-size: 8pt; color: #475569;">${t+1}</td>
          <td style="font-weight: 700; color: #059669; font-size: 8pt;">${e.category||`-`}</td>
          <td style="font-size: 8pt; color: #0f172a;">
            <strong>${e.name||`-`}</strong>
            ${r===`fullday`?o:``}
          </td>
          ${i}
          <td style="text-align: center; font-weight: 700; font-size: 8pt; color: #0f172a;">${n}/${a.length}</td>
        </tr>
      `}).join(``),H=`
      <div class="legend-row">
        <span><strong>Keterangan Status:</strong> B = Baik (Berjamaah/Lengkap) · K = Kurang (Munfarid/Terlambat) · X = Belum/Tidak Dikerjakan · — = N/A (Izin Syar'i)</span>
        <span>${r===`fullday`?`Agenda rumah diverifikasi melalui kerjasama orang tua`:`Agenda 24 jam dalam pantauan asrama`}</span>
      </div>
      <div class="notes-content-box">
        <strong>Catatan Pembimbing / Evaluasi Pekanan:</strong><br>
        <span style="font-style: italic;">
          ${l||`Alhamdulillah, ananda ${j} menunjukkan komitmen ibadah yang positif pada pekan ini dengan persentase ketercapaian ${c}%. Semoga senantiasa istiqamah dalam menjaga shalat berjamaah dan adab harian.`}
        </span>
      </div>
    `);let U=b.contentWindow.document;U.open(),U.write(`
    <!DOCTYPE html>
    <html lang="id">
    <head>
      <meta charset="UTF-8">
      <title>Mutabaah_${j.replace(/\\s+/g,`_`)}</title>
      <style>
        @page {
          size: A4 ${y};
          margin: 12mm 15mm;
        }
        * { box-sizing: border-box; }
        body {
          font-family: 'Inter', Arial, Helvetica, sans-serif;
          font-size: 8.5pt;
          color: #0f172a;
          background: #ffffff;
          margin: 0;
          padding: 0;
          line-height: 1.3;
          -webkit-print-color-adjust: exact;
          print-color-adjust: exact;
        }
        .print-official-header {
          display: grid;
          grid-template-columns: 75px 1fr 75px;
          align-items: center;
          gap: 14px;
          padding-bottom: 4px;
        }
        .print-logo-left-box, .print-unit-logo-wrapper {
          width: 70px;
          height: 70px;
          display: flex;
          align-items: center;
          justify-content: center;
        }
        .print-logo-left-img, .print-logo-right-img {
          max-width: 70px;
          max-height: 70px;
          width: auto;
          height: auto;
          object-fit: contain;
          display: block;
        }
        .print-center-box {
          text-align: center;
          padding: 0 4px;
        }
        .print-org-name {
          font-size: 11pt;
          font-weight: 800;
          color: #0f172a;
          letter-spacing: 0.5px;
          text-transform: uppercase;
          margin: 0 0 2px 0;
        }
        .print-school-unit {
          font-size: 11.5pt;
          font-weight: 900;
          color: #047857;
          letter-spacing: 0.3px;
          text-transform: uppercase;
          margin: 0 0 2px 0;
        }
        .print-address {
          font-size: 7.5pt;
          font-weight: 500;
          color: #475569;
          margin: 1px 0 0 0;
        }
        .print-logo-right-box {
          width: 75px;
          display: flex;
          align-items: center;
          justify-content: center;
        }
        .print-header-divider {
          border-top: 2.5px solid #0f172a;
          border-bottom: 1px solid #0f172a;
          height: 4px;
          margin-top: 5px;
          margin-bottom: 10px;
        }
        .print-doc-title-container {
          text-align: center;
          margin-bottom: 10px;
        }
        .print-doc-title {
          font-size: 12pt;
          font-weight: 900;
          color: #047857;
          letter-spacing: 0.5px;
          text-transform: uppercase;
          margin: 0;
        }
        .print-doc-period {
          font-size: 8.5pt;
          font-weight: 700;
          color: #334155;
          margin-top: 2px;
        }
        .student-header-grid {
          display: grid;
          grid-template-columns: 1fr 1fr;
          gap: 3px 20px;
          margin-bottom: 10px;
          font-size: 8.5pt;
          font-weight: 700;
          background: #f8fafc;
          border: 1px solid #cbd5e1;
          border-radius: 6px;
          padding: 8px 12px;
        }
        .student-header-col {
          display: flex;
          align-items: center;
        }
        .student-header-label {
          width: 110px;
          color: #475569;
          font-weight: 600;
        }
        .student-header-val {
          color: #0f172a;
          font-weight: 800;
        }
        .data-table {
          width: 100%;
          border-collapse: collapse;
          margin-bottom: 8px;
        }
        .data-table th {
          background: #ecfdf5;
          color: #047857;
          font-weight: 800;
          font-size: 7.5pt;
          border: 1px solid #cbd5e1;
          padding: 5px 6px;
          text-align: center;
        }
        .data-table td {
          font-size: 8pt;
          border: 1px solid #cbd5e1;
          padding: 4px 6px;
        }
        .legend-row {
          display: flex;
          align-items: center;
          justify-content: space-between;
          font-size: 7.5pt;
          color: #475569;
          margin-bottom: 8px;
          padding: 4px 6px;
          background: #f8fafc;
          border-radius: 4px;
        }
        .notes-content-box {
          border: 1px solid #cbd5e1;
          border-radius: 6px;
          padding: 8px 10px;
          font-size: 8pt;
          color: #1e293b;
          background: #fffbeb;
          margin-bottom: 12px;
        }
        .signatures-grid {
          display: grid;
          grid-template-columns: 1fr 1fr 1fr;
          gap: 16px;
          text-align: center;
          margin-top: 14px;
          page-break-inside: avoid;
        }
        .sig-role {
          font-size: 8pt;
          color: #475569;
          margin-bottom: 45px;
        }
        .sig-name {
          font-size: 8.5pt;
          font-weight: 800;
          color: #0f172a;
          border-top: 1px solid #94a3b8;
          display: inline-block;
          min-width: 140px;
          padding-top: 4px;
        }
        tr { page-break-inside: avoid; }
      </style>
    </head>
    <body>
      ${A}

      <!-- DATA IDENTITAS SISWA -->
      <div class="student-header-grid">
        <div class="student-header-col">
          <span class="student-header-label">Nama Siswa</span>
          <span class="student-header-val">: ${j}</span>
        </div>
        <div class="student-header-col">
          <span class="student-header-label">Orang Tua / Wali</span>
          <span class="student-header-val">: ${M}</span>
        </div>
        <div class="student-header-col">
          <span class="student-header-label">Kelas / Rombel</span>
          <span class="student-header-val">: ${P}</span>
        </div>
        <div class="student-header-col">
          <span class="student-header-label">NIS / NISN</span>
          <span class="student-header-val">: ${N}</span>
        </div>
        <div class="student-header-col">
          <span class="student-header-label">Program Sekolah</span>
          <span class="student-header-val">: ${L}</span>
        </div>
        <div class="student-header-col">
          <span class="student-header-label">Wali Kelas / Musyrif</span>
          <span class="student-header-val">: ${F}</span>
        </div>
        <div class="student-header-col" style="grid-column: span 2;">
          <span class="student-header-label">${v===`bulanan`?`Capaian Bulanan`:v===`semester`?`Capaian Semester`:`Capaian Pekanan`}</span>
          <span class="student-header-val" style="color: #047857;">: ${v===`semester`?`92% (Predikat A / Sangat Baik)`:v===`bulanan`?`89% (Predikat Jayyid Jiddan)`:`${c}% Terlaksana`}</span>
        </div>
      </div>

      <!-- TABEL MATRIKS / REKAPITULASI AGENDA MUTABAAH -->
      <table class="data-table">
        <thead>
          ${B}
        </thead>
        <tbody>
          ${V||`<tr><td colspan="10" style="text-align: center; padding: 12px;">Tidak ada agenda mutaba'ah yang tersedia.</td></tr>`}
        </tbody>
      </table>

      <!-- KETERANGAN & CATATAN WALI KELAS -->
      ${H}

      <!-- KOTAK TANDA TANGAN 3 PIHAK -->
      <div class="signatures-grid">
        <div>
          <div class="sig-role">Orang Tua / Wali Murid</div>
          <div class="sig-name">( ${M} )</div>
        </div>
        <div>
          <div class="sig-role">Wali Kelas / Pembimbing</div>
          <div class="sig-name">${F}</div>
        </div>
        <div>
          <div class="sig-role">Kepala Sekolah / Mudir Unit</div>
          <div class="sig-name">${I}</div>
        </div>
      </div>
    </body>
    </html>
  `),U.close();let W=!1,G=()=>{if(!W){W=!0;try{if(b.contentWindow){if(b.contentWindow.focus(),typeof window<`u`&&(window.__DARELIMAN_PREVENT_MODAL_BLOCK__||window.__DARELIMAN_PREVENT_MODAL_BLOCK__)){window.__LAST_PRINT_IFRAME_DOC__=U.documentElement.outerHTML;return}b.contentWindow.print()}}catch{}}},K=()=>{try{let e=b.contentWindow?.document?.images||[],t=0;for(let n=0;n<e.length;n++)e[n].complete||(t++,e[n].onload=e[n].onerror=()=>{t--,t<=0&&G()});t===0?G():setTimeout(G,1200)}catch{G()}};b.onload=()=>setTimeout(K,150),setTimeout(G,1500)}function A(e){if(!e||!e.kop){t?.error(`Gagal memuat data matriks jadwal.`);return}let{kop:n,kelas:r,time_slots:i=[],matrix_rows:a=[]}=e,o=!!n.is_boarding,s=d(n.logo_yayasan||`/assets/images/logo.png`),c=d(n.logo_unit||`/assets/logos/sdit.svg`),l=new Intl.DateTimeFormat(`id-ID`,{day:`numeric`,month:`long`,year:`numeric`}).format(new Date),u=a.map(e=>{let t=e.no,n=e.time?.label||`${e.time?.start||``} - ${e.time?.end||``}`,r=e.days||{},i=[1,2,3,4,5].map(e=>r[e]).filter(Boolean);return i.length>0&&i.every(e=>e.activity_type===`activity`&&e.subject_name===i[0].subject_name)?`
        <tr class="activity-row">
          <td class="text-center font-bold">${t}</td>
          <td class="text-center font-bold text-red">${n}</td>
          <td colspan="10" class="activity-cell font-bold text-center">${(i[0].subject_name||i[0].activity_name||`KEGIATAN`).toUpperCase()}</td>
          <td class="text-center">${r[6]?.subject_name||`-`}</td>
        </tr>
      `:`
      <tr>
        <td class="text-center">${t}</td>
        <td class="text-center font-bold">${n}</td>
        <!-- Senin -->
        <td class="mapel-cell">${r[1]?.subject_name||`-`}</td>
        <td class="guru-cell">${r[1]?.teacher_name||`-`}</td>
        <!-- Selasa -->
        <td class="mapel-cell">${r[2]?.subject_name||`-`}</td>
        <td class="guru-cell">${r[2]?.teacher_name||`-`}</td>
        <!-- Rabu -->
        <td class="mapel-cell">${r[3]?.subject_name||`-`}</td>
        <td class="guru-cell">${r[3]?.teacher_name||`-`}</td>
        <!-- Kamis -->
        <td class="mapel-cell">${r[4]?.subject_name||`-`}</td>
        <td class="guru-cell">${r[4]?.teacher_name||`-`}</td>
        <!-- Jumat -->
        <td class="mapel-cell">${r[5]?.subject_name||`-`}</td>
        <td class="guru-cell">${r[5]?.teacher_name||`-`}</td>
        <!-- Sabtu -->
        <td class="sabtu-cell text-center font-semibold">${r[6]?.subject_name||`-`}</td>
      </tr>
    `}).join(``),f=`
    <!DOCTYPE html>
    <html lang="id">
    <head>
      <meta charset="UTF-8" />
      <title>Jadwal Pelajaran - ${r?.nama_kelas||`Resmi`}</title>
      <style>
        @page {
          size: A4 landscape;
          margin: 8mm 10mm;
        }
        * {
          box-sizing: border-box;
          margin: 0;
          padding: 0;
        }
        body {
          font-family: 'Times New Roman', Times, serif, Arial, sans-serif;
          color: #111827;
          background: #fff;
          font-size: 10.5px;
          line-height: 1.25;
        }
        .container {
          width: 100%;
        }
        /* KOP SURAT RESMI */
        .kop-table {
          width: 100%;
          border-collapse: collapse;
          margin-bottom: 4px;
        }
        .kop-table td {
          vertical-align: middle;
          border: none;
        }
        .kop-logo {
          width: 65px;
          height: 65px;
          object-fit: contain;
        }
        .kop-center {
          text-align: center;
          padding: 0 10px;
        }
        .kop-yayasan {
          font-size: 14px;
          font-weight: 800;
          letter-spacing: 0.5px;
          color: #047857;
          text-transform: uppercase;
        }
        .kop-unit {
          font-size: 15px;
          font-weight: 900;
          color: #111827;
          margin: 1px 0;
          text-transform: uppercase;
        }
        .kop-info {
          font-size: 9.5px;
          color: #374151;
        }
        .kop-divider-thick {
          border-top: 2.5px solid #000;
          margin-top: 4px;
        }
        .kop-divider-thin {
          border-top: 1px solid #000;
          margin-top: 1.5px;
          margin-bottom: 8px;
        }

        /* HEADER DOKUMEN */
        .doc-title {
          text-align: center;
          font-size: 13px;
          font-weight: 900;
          text-transform: uppercase;
          margin-bottom: 2px;
          text-decoration: underline;
        }
        .doc-meta {
          display: flex;
          justify-content: space-between;
          font-size: 10px;
          font-weight: 700;
          margin-bottom: 6px;
        }

        /* MATRIKS TABEL */
        table.matrix-table {
          width: 100%;
          border-collapse: collapse;
          border: 1.5px solid #1E3A8A;
          font-size: 9px;
        }
        table.matrix-table th, table.matrix-table td {
          border: 1px solid #1E3A8A;
          padding: 3.5px 3px;
          vertical-align: middle;
        }
        table.matrix-table th {
          background-color: #E0E7FF;
          color: #1E3A8A;
          font-weight: 800;
          text-align: center;
        }
        .text-center { text-align: center; }
        .font-bold { font-weight: 700; }
        .text-red { color: #DC2626; }
        .activity-row td {
          background-color: #FEF08A !important;
          color: #B91C1C;
        }
        .activity-cell {
          letter-spacing: 0.5px;
          font-size: 9.5px;
        }
        .mapel-cell {
          font-weight: 700;
          color: #111827;
        }
        .guru-cell {
          color: #374151;
          font-size: 8.5px;
        }
        .sabtu-cell {
          background-color: #F8FAFC;
          font-size: 8.5px;
        }

        /* SIGNATURE SECTION */
        .sign-table {
          width: 100%;
          margin-top: 10px;
          border-collapse: collapse;
          font-size: 10px;
        }
        .sign-table td {
          border: none;
          vertical-align: top;
        }
        .sign-date {
          text-align: right;
          margin-bottom: 30px;
        }
        .sign-box {
          height: 48px;
        }
      </style>
    </head>
    <body>
      <div class="container">
        <!-- KOP RESMI -->
        <table class="kop-table">
          <tr>
            <td style="width: 70px; text-align: left;">
              ${s?`<img src="${s}" class="kop-logo" alt="Logo Yayasan" />`:``}
            </td>
            <td class="kop-center">
              <div class="kop-yayasan">${n.yayasan_nama||`YAYASAN DAR EL - IMAN`}</div>
              <div class="kop-unit">${n.unit_nama||`UNIT PENDIDIKAN`}</div>
              <div class="kop-info">
                ${[n.unit_alamat||n.yayasan_alamat,n.unit_telepon?`Telp: ${n.unit_telepon}`:``,n.unit_email?`Email: ${n.unit_email}`:``].filter(Boolean).join(` | `)}
              </div>
              <div class="kop-info" style="font-weight: 600; margin-top: 1px;">
                ${[n.npsn?`NPSN: ${n.npsn}`:``,n.akreditasi?`Akreditasi: ${n.akreditasi}`:``,o?`Program: Boarding School (Pesantren)`:`Program: Full Day School`].filter(Boolean).join(` • `)}
              </div>
            </td>
            <td style="width: 70px; text-align: right;">
              ${c?`<img src="${c}" class="kop-logo" alt="Logo Unit" />`:``}
            </td>
          </tr>
        </table>

        <div class="kop-divider-thick"></div>
        <div class="kop-divider-thin"></div>

        <!-- TITLE & META -->
        <div class="doc-title">
          JADWAL PELAJARAN DAN KEGIATAN HARIAN ${o?`SANTRI`:`PESERTA DIDIK`}
        </div>
        <div class="doc-meta">
          <div>
            <span>KELAS / ROMBEL : </span><strong>${r?.nama_kelas||`-`}</strong>
            <span style="margin-left: 12px;">WALI KELAS : </span><strong>${r?.wali_kelas||`-`}${r?.wali_kelas_niy?` (NIY ${r.wali_kelas_niy})`:``}</strong>
          </div>
          <div>
            <span>SEMESTER / T.A : </span><strong>${r?.semester||`Ganjil`} ${r?.tahun_ajaran||`2026/2027`}</strong>
            <span style="margin-left: 12px;">SISTEM : </span><strong>${o?`BOARDING`:`FULL DAY`}</strong>
          </div>
        </div>

        <!-- MATRIX TABLE -->
        <table class="matrix-table">
          <thead>
            <tr>
              <th rowspan="2" style="width: 25px;">No.</th>
              <th rowspan="2" style="width: 90px;">Waktu / Jam</th>
              <th colspan="2">Senin</th>
              <th colspan="2">Selasa</th>
              <th colspan="2">Rabu</th>
              <th colspan="2">Kamis</th>
              <th colspan="2">Jum'at</th>
              <th rowspan="2" style="width: 85px;">Sabtu<br/>(Ekstrakurikuler)</th>
            </tr>
            <tr>
              <th style="width: 70px;">Pelajaran</th>
              <th style="width: 55px;">Guru</th>
              <th style="width: 70px;">Pelajaran</th>
              <th style="width: 55px;">Guru</th>
              <th style="width: 70px;">Pelajaran</th>
              <th style="width: 55px;">Guru</th>
              <th style="width: 70px;">Pelajaran</th>
              <th style="width: 55px;">Guru</th>
              <th style="width: 70px;">Pelajaran</th>
              <th style="width: 55px;">Guru</th>
            </tr>
          </thead>
          <tbody>
            ${u||`<tr><td colspan="13" class="text-center" style="padding: 15px;">Belum ada jadwal yang terdaftar untuk kelas ini di database.</td></tr>`}
          </tbody>
        </table>

        <!-- SIGNATURES -->
        <table class="sign-table">
          <tr>
            <td style="width: 50%; padding-left: 20px;">
              <div>Wali Kelas,</div>
              <div class="sign-box"></div>
              <div><strong>${r?.wali_kelas||`_____________________`}</strong></div>
              <div>${r?.wali_kelas_niy?`NIY. ${r.wali_kelas_niy}`:`NIY. -`}</div>
            </td>
            <td style="width: 50%; text-align: right; padding-right: 20px;">
              <div class="sign-date">Padang, ${l}</div>
              <div>Mengetahui,</div>
              <div><strong>Kepala ${n.unit_nama||`Sekolah`}</strong></div>
              <div class="sign-box"></div>
              <div><strong>${n.kepala_sekolah||`_____________________`}</strong></div>
            </td>
          </tr>
        </table>
      </div>
    </body>
    </html>
  `,p=document.createElement(`iframe`);p.style.position=`fixed`,p.style.right=`0`,p.style.bottom=`0`,p.style.width=`0`,p.style.height=`0`,p.style.border=`0`,document.body.appendChild(p);let m=p.contentWindow?.document||p.contentDocument;if(!m)return;m.open(),m.write(f),m.close();let h=!1,g=()=>{if(!h){h=!0;try{p.contentWindow&&(p.contentWindow.focus(),p.contentWindow.print())}catch{}setTimeout(()=>{try{document.body.removeChild(p)}catch{}},2e3)}};p.onload=()=>setTimeout(g,200),setTimeout(g,1500)}function j(e){let t=new URL(n.defaults.baseURL,window.location.origin).origin,r=e=>{if(!e||typeof e!=`string`)return``;if(e.startsWith(`/`))return`${t}${e}`;try{let n=new URL(e,t);return n.pathname&&n.pathname.startsWith(`/storage/`)?`${t}${n.pathname}${n.search}`:n.href}catch{return e}};return{...e,logo_url:r(e.logo_url),favicon_url:r(e.favicon_url)}}var M={async get(){return j((await n.get(`/site-settings`)).data.data)},async update(e,t={}){let r=new FormData;return Object.entries(e).forEach(([e,t])=>{typeof t==`boolean`?r.append(e,t?`1`:`0`):typeof t==`object`&&t&&!(t instanceof File)&&!(t instanceof Blob)?r.append(e,JSON.stringify(t)):r.append(e,t??``)}),t.logo&&r.append(`logo`,t.logo),t.favicon&&r.append(`favicon`,t.favicon),j((await n.post(`/site-settings`,r,{headers:{"Content-Type":`multipart/form-data`}})).data.data)}},N={terminology:{siswa:`Siswa`,siswa_plural:`Siswa / Santri`,guru:`Guru`,guru_plural:`Guru & Pendidik`,kelas:`Kelas / Rombel`,sekolah:`Sekolah / Madrasah`,yayasan:`Yayasan`,kepala_sekolah:`Kepala Sekolah`,wali_kelas:`Wali Kelas`,asrama:`Asrama / Pondok`,musyrif:`Musyrif / Pembina`,mata_pelajaran:`Mata Pelajaran`,halaqah:`Halaqah Tahfizh`},common:{simpan:`Simpan`,batal:`Batal`,tambah:`Tambah`,ubah:`Ubah`,hapus:`Hapus`,kembali:`Kembali`,ekspor:`Ekspor`,impor:`Impor`,cetak:`Cetak`,cari:`Cari data...`,reset:`Reset`,filter:`Filter Data`,semua:`Semua`,aksi:`Aksi`,status:`Status`,aktif:`Aktif`,nonaktif:`Non-Aktif`,detail:`Detail`,tutup:`Tutup`,konfirmasi:`Konfirmasi`,berhasil:`Berhasil`,gagal:`Gagal`,memuat:`Memuat data...`,tidak_ada_data:`Tidak ada data yang tersedia`},navigation:{dashboard:`Dashboard Utama`,master_data:`Data Induk`,kesiswaan:`Kesiswaan`,akademik:`Akademik & LMS`,absensi:`Absensi Digital`,tahfizh:`Tahfizh Al-Qur'an`,mutabaah:`Mutaba'ah Yaumiyyah`,kepegawaian:`Pegawai & SDM`,laporan:`Laporan Terpadu`,pengaturan:`Pengaturan Sistem`},students:{title:`Data Induk Siswa & Santri`,subtitle:`Kelola data kesiswaan terpadu, nomor induk nasional, rombel, dan mutasi santri.`,add_button:`Tambah Siswa Baru`,import_button:`Impor Data`,export_button:`Ekspor Excel`,print_button:`Cetak Kartu`,filter_unit:`Pilih Unit Sekolah`,filter_class:`Pilih Kelas`,col_nis:`NIS / NISN`,col_name:`Nama Lengkap Siswa`,col_class:`Kelas & Rombel`,col_unit:`Unit Pendidikan`,col_parent:`Orang Tua / Wali`,col_status:`Status Keaktifan`},employees:{title:`Data Direktori Guru & Pegawai`,subtitle:`Kelola database pendidik, nomor registrasi NUPTK, unit penugasan, dan status kepegawaian.`,add_button:`Tambah Pegawai Baru`,col_nip:`NIP / NUPTK`,col_name:`Nama Lengkap & Gelar`,col_role:`Jabatan / Penugasan`,col_unit:`Unit Kerja`,col_status:`Status Pegawai`},attendance:{title:`Presensi & Kehadiran Terpadu`,gate_title:`Presensi Gerbang Digital (NFC / QR)`,class_title:`Presensi Kelas Harian`,present:`Hadir`,sick:`Sakit`,permit:`Izin`,absent:`Alpa`,late:`Terlambat`},tahfizh:{title:`Monitoring Tahfizh Al-Qur'an`,subtitle:`Pencatatan setoran hafalan Ziyadah, Muraja'ah, dan target Juziyyah santri.`,add_setoran:`Input Setoran Hafalan`,ziyadah:`Ziyadah (Hafalan Baru)`,murajaah:`Muraja'ah (Pengulangan)`,surah:`Surah`,ayat:`Ayat`,juz:`Juz`},mutabaah:{title:`Mutaba'ah Yaumiyyah Terpadu`,subtitle:`Monitoring kedisiplinan ibadah harian santri dan verifikasi orang tua.`,prayer:`Shalat Fardhu Berjamaah`,tilawah:`Tilawah Mandiri`,dhuha:`Shalat Dhuha`,tahajjud:`Qiyamul Lail`},ujian:{title:`Kisi-Kisi & Penilaian Ujian`,jenis_uh:`Ulangan Harian (UH)`,jenis_pts:`Penilaian Tengah Semester (PTS)`,jenis_pas:`Penilaian Akhir Semester (PAS)`,jenis_cbt:`Computer Based Test (CBT)`,jenis_remedial:`Ujian Remedial`,singkatan_uh:`UH`,singkatan_pts:`PTS`,singkatan_pas:`PAS`,singkatan_cbt:`CBT`,singkatan_remedial:`Remedial`,kognitif_c1:`C1 - Mengingat`,kognitif_c2:`C2 - Memahami`,kognitif_c3:`C3 - Mengaplikasikan`,kognitif_c4:`C4 - Menganalisis`,kognitif_c5:`C5 - Mengevaluasi`,kognitif_c6:`C6 - Mencipta`}},P=`pengaturan_dashboard`;function F(e,t){if(!t||typeof t!=`object`||Array.isArray(t))return e;let n={...e};for(let[e,r]of Object.entries(t))r&&typeof r==`object`&&!Array.isArray(r)&&n[e]&&typeof n[e]==`object`?n[e]=F(n[e],r):r!=null&&r!==``&&(n[e]=r);return n}function I(e,t,n=``){if(!e||!t)return n;let r=t.split(`.`),i=e;for(let e of r)if(i&&typeof i==`object`&&e in i)i=i[e];else return n;return i!=null&&i!==``?i:n}var L=[{id:`faq-1`,category:`Keamanan & Akun`,question:`Bagaimana cara mengganti kata sandi (password) akun Dareliman Edu saya?`,answer:`Anda dapat mengubah kata sandi kapan saja demi keamanan akun:
1. Buka menu Profil Akun di pojok kanan atas topbar.
2. Pilih tab Keamanan & Kata Sandi.
3. Masukkan kata sandi lama, lalu ketikkan kata sandi baru minimal 8 karakter.
4. Klik Simpan Perubahan Kata Sandi.

*Jika Anda lupa kata sandi lama, silakan hubungi Administrator TU Sekolah untuk mengajukan reset password.*`,tags:[`password`,`ganti password`,`lupa password`,`profil`,`keamanan`,`akun`],actionUrl:`/dashboard/profil-akun`,actionLabel:`Buka Profil Akun`},{id:`faq-2`,category:`Absensi Digital`,question:`Bagaimana prosedur penanganan siswa yang tidak melakukan tap kartu di gerbang?`,answer:`Jika siswa lupa membawa kartu NFC/QR atau gerbang sedang dalam perawatan:
1. Wali Kelas atau TU dapat masuk ke menu Absensi > Koreksi & Permohonan Izin.
2. Pilih nama siswa yang bersangkutan pada tanggal berjalan.
3. Ubah status kehadiran secara manual menjadi Hadir (Koreksi TU/Walas) atau masukkan keterangan Izin/Sakit.
4. Simpan data agar sistem merekap kehadiran secara akurat pada laporan harian.`,tags:[`absensi`,`gerbang`,`kartu nfc`,`qr code`,`koreksi`,`walas`,`tu`],actionUrl:`/absensi/koreksi`,actionLabel:`Halaman Koreksi Absensi`},{id:`faq-3`,category:`Tahfizh & Mutabaah`,question:`Bagaimana cara input setoran Ziyadah & Murajaah harian santri/siswa?`,answer:`Guru Tahfizh atau Musyrif dapat mencatat hafalan siswa dengan langkah berikut:
1. Akses menu Tahfizh > Input Setoran.
2. Pilih halaqah, kelas, dan nama santri.
3. Pilih Jenis Setoran (Ziyadah hafalan baru atau Muraja'ah pengulangan).
4. Tentukan Surah, Ayat Awal hingga Ayat Akhir, Nilai/Predikat Kelancaran, serta Catatan Tajwid.
5. Klik Simpan Setoran. Wali murid akan otomatis menerima pemberitahuan di Portal Orang Tua.`,tags:[`tahfizh`,`setoran`,`ziyadah`,`murajaah`,`quran`,`halaqah`,`musyrif`],actionUrl:`/dashboard/tahfizh`,actionLabel:`Kelola Tahfizh`},{id:`faq-4`,category:`Akademik & LMS`,question:`Bagaimana cara mencetak Rapor Pembelajaran & LMS siswa?`,answer:`Untuk mencetak Rapor Semester maupun Rapor Perkembangan:
1. Wali Kelas atau Divisi Akademik masuk ke menu Akademik / LMS > Nilai & Rapor.
2. Pilih Tahun Ajaran, Semester, dan Rombel Kelas.
3. Klik tombol Pratinjau Rapor pada siswa yang diinginkan atau gunakan tombol Cetak Masal (PDF).
4. Pastikan semua nilai formatif, sumatif, dan catatan wali kelas sudah terisi lengkap.`,tags:[`rapor`,`lms`,`cetak pdf`,`nilai`,`akademik`,`semester`,`walas`],actionUrl:`/dashboard/akademik/nilai-rapor`,actionLabel:`Menu Nilai & Rapor`},{id:`faq-5`,category:`Kesiswaan`,question:`Bagaimana cara melakukan pengajuan Mutasi Siswa masuk/keluar?`,answer:`Proses Administrasi Mutasi Siswa dikelola melalui portal Tata Usaha & Yayasan:
1. Masuk ke Kesiswaan > Data Siswa atau Dashboard Yayasan > Mutasi Siswa.
2. Klik tombol Tambah Data Mutasi.
3. Pilih status (Mutasi Masuk atau Mutasi Keluar), masukkan nomor surat keputusan, sekolah tujuan/asal, dan dokumen pendukung.
4. Setelah disetujui oleh Kepala Sekolah & Yayasan, status aktif siswa akan disesuaikan secara otomatis.`,tags:[`mutasi`,`siswa`,`kesiswaan`,`pindah sekolah`,`surat`,`yayasan`],actionUrl:`/dashboard/yayasan/mutasi-siswa`,actionLabel:`Menu Mutasi Siswa`},{id:`faq-6`,category:`Absensi Digital`,question:`Bagaimana verifikasi permohonan surat Izin / Sakit siswa dari Orang Tua?`,answer:`Wali Kelas dapat memverifikasi permohonan izin online yang diajukan orang tua melalui Portal Orang Tua:
1. Buka menu Absensi > Verifikasi Izin.
2. Anda akan melihat daftar surat izin masuk lengkap dengan foto/lampiran surat dokter.
3. Klik tombol Setujui atau Tolak disertai alasan jika diperlukan.
4. Status absensi siswa pada rentang tanggal tersebut akan otomatis berubah di rekap harian & bulanan.`,tags:[`izin`,`sakit`,`verifikasi`,`orang tua`,`walas`,`absensi`],actionUrl:`/absensi/verifikasi-izin`,actionLabel:`Verifikasi Surat Izin`},{id:`faq-7`,category:`Keamanan & Akun`,question:`Saya memiliki pesan error "Akses Ditolak / Forbidden", apa artinya?`,answer:`Pesan "Akses Ditolak" muncul apabila akun Anda tidak memiliki Hak Akses / Permission Role untuk membuka halaman tersebut:
- Dareliman Edu menerapkan sistem perizinan ketat berdasarkan peran (Super Admin, Yayasan, Kepsek, Guru, TU, Musyrif, Orang Tua, Siswa).
- Jika Anda merasa seharusnya berhak mengakses halaman tersebut, silakan hubungi Operator IT / TU untuk memperbarui Hak Akses akun Anda pada menu Master Hak Akses.`,tags:[`akses ditolak`,`forbidden`,`hak akses`,`role`,`permission`,`admin`],actionUrl:null,actionLabel:null},{id:`faq-8`,category:`Kepegawaian`,question:`Bagaimana cara memperbarui data profil Guru & Pegawai?`,answer:`Perubahan data mandiri pegawai dapat dilakukan di menu Profil Akun tab Informasi Pribadi.
Untuk perubahan data administratif seperti Nomor NUPTK, SK Pengangkatan, Jabatan Struktural, dan Unit Penugasan, pengubahan harus dilakukan oleh Staf TU / HRD melalui menu Pegawai & SDM.`,tags:[`pegawai`,`guru`,`sdm`,`nuptk`,`sk`,`profil`,`tu`],actionUrl:`/dashboard/profil-akun`,actionLabel:`Kelola Profil Pegawai`}],R=[{id:`man-1`,title:`Buku Panduan Guru & Wali Kelas Dareliman Edu`,version:`v2.4 (Terbaru 2026)`,size:`3.8 MB`,format:`PDF`,target:`Guru Mata Pelajaran, Guru Tahfizh, Wali Kelas`,desc:`Panduan lengkap penginputan absensi kelas, LMS, kisi-kisi, penugasan, dan pengisian catatan rapor.`,url:`#`},{id:`man-2`,title:`Buku Panduan Tata Usaha & Staf Administrasi`,version:`v2.4 (Terbaru 2026)`,size:`4.5 MB`,format:`PDF`,target:`Operator TU, Staf Kepegawaian, Admin Unit`,desc:`Petunjuk operasional data kesiswaan, mutasi, master data tahun ajaran, dan pengelolaan akun pengguna.`,url:`#`},{id:`man-3`,title:`Buku Panduan Musyrif & Guru Tahfizh Al-Qur’an`,version:`v2.1 (Terbaru 2026)`,size:`2.9 MB`,format:`PDF`,target:`Musyrif Asrama, Ustadz Tahfizh, Pembimbing`,desc:`Manual pencatatan setoran ziyadah, muraja’ah, rekap juziyyah, serta absensi ibadah santri.`,url:`#`},{id:`man-4`,title:`Buku Panduan Portal Orang Tua & Siswa`,version:`v1.8 (Terbaru 2026)`,size:`2.1 MB`,format:`PDF`,target:`Wali Murid & Seluruh Siswa/Santri`,desc:`Panduan pemantauan kehadiran anak, pengajuan izin online, grafik mutabaah, dan nilai rapor digital.`,url:`#`}],z={application_name:`Dareliman Edu`,school_name:`Yayasan Pendidikan Islam`,logo_text:`SIT`,logo_url:`/logo.png`,favicon_url:`/favicon.ico`,footer_text:`Jl. Pendidikan No. 1, Kota Padang`,address:``,phone:``,website:``,email:``,sk_pendirian:``,motto:``,bank_name:``,bank_account_number:``,bank_account_name:``,bsi_va_prefix:`9023`,bsi_va_format:`{PREFIX}{NIS}`,card_rules_student:``,card_rules_employee:``,card_footer_motto:``,mapbox_token:``,sipdei_base_url:`https://sipdei.dareliman.tech`,sipdei_api_key:``,sipdei_cache_ttl:600,header_style:`light`,header_sticky:!0,sidebar_style:`light`,sidebar_position:`left`,sidebar_collapsed:!1,template:`modern`,sidebar_color:`#059669`,sidebar_accent_color:`#10B981`,body_color:`#F2FBF7`,header_color:`#FFFFFF`,custom_faqs:L,custom_manuals:R,custom_labels:N,breadcrumb_divider:`chevron`,breadcrumb_show_home:!0};function B(){try{let e=JSON.parse(localStorage.getItem(P)||`{}`);return(e.application_name===`Sistem Manajemen Sekolah Terpadu`||e.application_name===`Dareliman Edu`)&&(e.application_name=`Dareliman Edu`),{...z,...e,custom_faqs:e.custom_faqs||L,custom_manuals:e.custom_manuals||R,custom_labels:F(N,e.custom_labels)}}catch{return z}}function V(e){localStorage.setItem(P,JSON.stringify(e))}var H=e((e,t)=>({pengaturan:B(),loading:!1,initialized:!1,async muatPengaturan(n=!1){if(!(!n&&(t().loading||t().initialized))){e({loading:!0});try{let n=await M.get();(n?.application_name===`Sistem Manajemen Sekolah Terpadu`||n?.application_name===`Dareliman Edu`)&&(n.application_name=`Dareliman Edu`);let r={...z,...n,custom_faqs:Array.isArray(n.custom_faqs)?n.custom_faqs:t().pengaturan.custom_faqs??L,custom_manuals:Array.isArray(n.custom_manuals)?n.custom_manuals:t().pengaturan.custom_manuals??R,custom_labels:F(N,n.custom_labels||t().pengaturan.custom_labels)};V(r),e({pengaturan:r,initialized:!0})}catch{e({initialized:!0})}finally{e({loading:!1})}}},previewPengaturan(n){e({pengaturan:{...t().pengaturan,...n}})},async simpanPengaturan(n,r){try{let i=await M.update(n,r),a={...t().pengaturan,...n,...i,custom_labels:F(N,i.custom_labels||n.custom_labels||t().pengaturan.custom_labels)};return V(a),e({pengaturan:a,pendingSync:!1,lastSyncError:null}),a}catch(t){throw console.error(`[PengaturanStore] Gagal menyimpan pengaturan ke backend:`,t),e({pendingSync:!0,lastSyncError:t?.response?.data?.message||t?.message||`Gagal menyimpan ke server`}),t}}}));function U(e,t=``){return I(H(e=>e.pengaturan?.custom_labels),e,t)}function W(){return H(e=>e.pengaturan?.custom_labels)?.terminology||N.terminology}export{o as S,f as _,H as a,l as b,M as c,S as d,T as f,x as g,O as h,U as i,E as l,k as m,R as n,W as o,A as p,z as r,N as s,L as t,w as u,C as v,s as x,c as y};