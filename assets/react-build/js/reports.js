import{r as c,_ as t,j as o,s as u}from"./index-9c2c3e00.js";import{M as K,A as Z}from"./mixpanel-bc4ea6b5.js";import{R as ee}from"./data-skeleton-7ea2d889.js";import{B as j}from"./button-cfe778e2.js";import{i as te,u as ie}from"./use-bootstrap-05e8c23b.js";import"./clsx-0839fdbe.js";const i="llmagnet-llm-txt-generator",R="/wp-admin/admin.php?page=llmagnet-ai-seo-optimizer-pricing";function W({children:m,message:v}){const[b,n]=c.useState(!1),p=c.useRef(null),x=()=>{p.current&&(clearTimeout(p.current),p.current=null),n(!0)},h=()=>{p.current&&clearTimeout(p.current),p.current=setTimeout(()=>n(!1),300)};return c.useEffect(()=>()=>{p.current&&clearTimeout(p.current)},[]),o.jsxs("div",{className:"relative inline-flex",onMouseEnter:x,onMouseLeave:h,onFocusCapture:x,onBlurCapture:h,children:[m,b&&o.jsx("div",{className:"absolute bottom-full left-0 z-40 pb-2",onMouseEnter:x,onMouseLeave:h,children:o.jsxs("div",{className:"w-72 max-w-[calc(100vw-3rem)] rounded-lg bg-gray-900 p-3 text-left shadow-xl",children:[o.jsx("p",{className:"mb-2 text-xs leading-relaxed text-gray-100",children:v}),o.jsxs("a",{href:R,className:"inline-flex items-center justify-center gap-1 rounded-md bg-gradient-to-r from-purple-500 to-pink-500 px-3 py-1.5 text-xs font-semibold text-white no-underline transition-opacity hover:opacity-90 hover:text-white",children:[o.jsx("svg",{className:"h-3 w-3",fill:"none",viewBox:"0 0 24 24",stroke:"currentColor",children:o.jsx("path",{strokeLinecap:"round",strokeLinejoin:"round",strokeWidth:2,d:"M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"})}),t("Upgrade",i)]}),o.jsx("span",{className:"absolute left-6 top-full h-0 w-0 border-x-8 border-t-8 border-x-transparent border-t-gray-900"})]})})]})}function se({apiRoot:m,apiNamespace:v,isPremium:_=!1,planData:b}){const n=b?b.plan_name!=="free"||b.is_trial:_,p=(b==null?void 0:b.plan_name)==="enterprise",[x,h]=c.useState(""),[S,E]=c.useState("weekly"),[C,V]=c.useState("09:00"),[g,N]=c.useState(null),[z,P]=c.useState(!1),[L,f]=c.useState(null),[T,B]=c.useState(!1),[A,y]=c.useState(null),[q,I]=c.useState(""),[w,M]=c.useState("classic"),[F,H]=c.useState(!0),[k,$]=c.useState({product_crawled:!1,traffic_drop:!1,new_bot_detected:!1});c.useEffect(()=>{(async()=>{var s;try{const d=await fetch(`${m}${v}/report-email`,{headers:{"X-WP-Nonce":((s=window.wpApiSettings)==null?void 0:s.nonce)||""}});if(d.ok){const e=await d.json();e.email&&h(e.email),e.template&&M(e.template),e.frequency&&E(e.frequency),e.send_time&&V(e.send_time),e.company_logo&&N(e.company_logo),e.event_alerts&&$({product_crawled:!!e.event_alerts.product_crawled,traffic_drop:!!e.event_alerts.traffic_drop,new_bot_detected:!!e.event_alerts.new_bot_detected})}}catch(d){console.error("Error fetching report settings:",d)}finally{H(!1)}})()},[m,v]);const O=(r={})=>{var s;return fetch(`${m}${v}/report-email`,{method:"POST",headers:{"Content-Type":"application/json","X-WP-Nonce":((s=window.wpApiSettings)==null?void 0:s.nonce)||""},body:JSON.stringify({email:x,template:w,frequency:S,send_time:C,company_logo:g,event_alerts:k,...r})})},G=async()=>{if(n&&!z){P(!0),f(null);try{const r=await O();if(!r.ok)throw new Error(`Error: ${r.status}`);const s=await r.json();s.success?(K(S,w,!!g),Z({has_email_reports:!!x}),f({type:"success",text:t("Report settings saved successfully.",i)})):f({type:"error",text:s.message||t("Failed to save settings.",i)})}catch(r){console.error("Error saving report settings:",r),f({type:"error",text:t("Failed to save settings. Please try again.",i)})}finally{P(!1),setTimeout(()=>{f(null)},3e3)}}},U=()=>{var s;if(!p)return;const r=(s=window.wp)==null?void 0:s.media({title:t("Select Company Logo",i),button:{text:t("Use this logo",i)},multiple:!1,library:{type:"image"}});r.on("select",()=>{const d=r.state().get("selection").first().toJSON();N({id:d.id,url:d.url})}),r.open()},D=()=>{N(null)},Y=async r=>{if(M(r),!!n)try{await O({template:r})}catch(s){console.error("Error saving template:",s)}},J=async()=>{var r;if(n&&!T){B(!0),y(null);try{const s=await fetch(`${m}${v}/send-report`,{method:"POST",headers:{"Content-Type":"application/json","X-WP-Nonce":((r=window.wpApiSettings)==null?void 0:r.nonce)||""}});if(!s.ok)throw new Error(`Error: ${s.status}`);const d=await s.json();d.success?y({type:"success",text:t("Analytics report has been sent to your email.",i)}):y({type:"error",text:d.message||t("Failed to send analytics report.",i)})}catch(s){console.error("Error sending report:",s),y({type:"error",text:t("Failed to send analytics report. Please try again later.",i)})}finally{B(!1),setTimeout(()=>{y(null)},5e3)}}},X={site_name:t("My Website",i),week_range:"Jan 15 - Jan 21, 2024",company_logo:(g==null?void 0:g.url)||null,weekly_stats:[{bot_name:"ChatGPT",visits:1250},{bot_name:"Claude",visits:890},{bot_name:"Perplexity",visits:645},{bot_name:"Gemini",visits:432},{bot_name:"Grok",visits:321}],all_time_stats:[{bot_name:"ChatGPT",visits:15230},{bot_name:"Claude",visits:10890},{bot_name:"Perplexity",visits:7645},{bot_name:"Gemini",visits:5432},{bot_name:"Grok",visits:3321}],visibility_score:{score:72,total_visits:3538,unique_pages:24,breakdown:{frequency:{score:85,weight:25,label:t("Crawl Frequency",i)},visit_type:{score:68,weight:20,label:t("Visit Types",i)},visit_count:{score:75,weight:25,label:t("Visit Volume",i)},page_status:{score:90,weight:15,label:t("Page Health",i)},url_type:{score:55,weight:15,label:t("URL Structure",i)}}}},l=r=>r>=75?"#22c55e":r>=50?"#eab308":"#ef4444",Q=r=>{const s={companyLogoAlt:t("Company Logo",i),logoAlt:t("Logo",i),llmBotAnalyticsReport:t("LLM Bot Analytics Report",i),aiVisibilityScore:t("AI Visibility Score",i),frequency:t("Frequency",i),visitTypes:t("Visit Types",i),volume:t("Volume",i),health:t("Health",i),url:t("URL",i),weeklySummary:t("Weekly Summary",i),botName:t("Bot Name",i),visits:t("Visits",i),allTimeBotVisits:t("All-Time Bot Visits",i),totalVisits:t("Total Visits",i),footerAutomated:t("This is an automated report generated by LLMagnet AI SEO Optimizer.",i),llmBotAnalytics:t("LLM Bot Analytics",i),weeklyVisits:t("Weekly Visits",i),bot:t("Bot",i),allTimeTotal:t("All-Time Total",i),total:t("Total",i),aiVisibilityReport:t("AI Visibility Report",i),visibilityScore:t("Visibility Score",i),weeklyBotVisits:t("Weekly Bot Visits",i),allTimeStatistics:t("All-Time Statistics",i),poweredBy:t("Powered by",i),dearAdministrator:t("Dear Administrator,",i),introLetter:t("Please find below the comprehensive analytics report for LLM bot visits to your website. This report covers your AI Visibility Score, weekly performance metrics, and cumulative all-time statistics.",i),weeklyPerformance:t("Weekly Performance Metrics",i),cumulativeStats:t("Cumulative Statistics",i),closingLetter:t("Should you require any additional information or have questions regarding this report, please do not hesitate to contact us.",i),respectfully:t("Respectfully,",i),automatedReporting:t("Automated Reporting System",i),weekOf:t("Week of",i),productName:t("LLMagnet AI SEO Optimizer",i),aiSeoOptimizer:t("AI SEO Optimizer",i),freq:t("Freq",i),types:t("Types",i),vol:t("Vol",i),visitsAcrossPages:(e,a)=>u(t("%1$s visits across %2$d pages",i),e,a),visitsPages:(e,a)=>u(t("%1$s visits • %2$d pages",i),e,a),weeklySummaryBody:e=>u(t("This report shows LLM bot visits to your website during the week of %s.",i),e),botVisitsWeek:e=>u(t("Bot Visits for the Week of %s",i),e),weekOfRange:e=>u(t("Week of %s",i),e),totalVisitsAcrossPages:(e,a)=>u(t("%1$s total visits across %2$d pages",i),e,a)},d={classic:e=>`
        <!DOCTYPE html>
        <html>
          <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <style>
              * { margin: 0; padding: 0; box-sizing: border-box; }
              body {
                font-family: Arial, sans-serif;
                line-height: 1.6;
                color: #333;
                max-width: 600px;
                margin: 0 auto;
                padding: 20px;
                background-color: #ffffff;
              }
              .header {
                background-color: #5d4066;
                color: white;
                padding: 20px;
                border-radius: 5px 5px 0 0;
                margin-bottom: 20px;
              }
              .header h1 { margin: 0 0 10px 0; font-size: 24px; }
              .header p { margin: 0; font-size: 14px; opacity: 0.9; }
              .summary {
                background-color: #f9f9f9;
                padding: 15px;
                border-radius: 5px;
                margin: 20px 0;
              }
              .summary h2 { margin: 0 0 10px 0; font-size: 18px; color: #333; }
              .summary p { margin: 0; font-size: 14px; color: #666; }
              .visibility-score-box {
                background-color: #ffffff;
                border-radius: 10px;
                padding: 20px;
                margin: 20px 0;
                color: #000000;
                text-align: center;
              }
              .visibility-score-box h2 { margin: 0 0 15px 0; font-size: 18px; font-weight: 500; }
              .score-circle {
                display: inline-block;
                width: 80px;
                height: 80px;
                border-radius: 50%;
                background: rgba(255,255,255,0.2);
                line-height: 80px;
                font-size: 32px;
                font-weight: bold;
                margin-bottom: 10px;
              }
              .score-details {
                display: flex;
                justify-content: space-around;
                margin-top: 15px;
                flex-wrap: wrap;
              }
              .score-item {
                text-align: center;
                padding: 5px 10px;
              }
              .score-item-label { font-size: 11px; opacity: 0.9; }
              .score-item-value { font-size: 16px; font-weight: bold; }
              .score-green { color: #22c55e; }
              .score-yellow { color: #eab308; }
              .score-red { color: #ef4444; }
              table {
                width: 100%;
                border-collapse: collapse;
                margin: 20px 0;
                background-color: white;
              }
              th, td { padding: 10px; border: 1px solid #ddd; text-align: left; }
              th { background-color: #f5f5f5; font-weight: bold; }
              .bot-name { font-weight: bold; }
              .visits { font-weight: bold; color: #a070b0; }
              h3 { margin: 20px 0 10px 0; font-size: 16px; color: #333; }
              .footer {
                margin-top: 30px;
                padding-top: 20px;
                border-top: 1px solid #ddd;
                font-size: 12px;
                color: #666;
              }
            </style>
          </head>
          <body>
            <div class="header">
              ${e.company_logo?`
                <div style="margin-bottom: 15px;">
                  <img src="${e.company_logo}" alt="${s.companyLogoAlt}" style="max-height: 50px; max-width: 150px; object-fit: contain;" />
                </div>
              `:""}
              <h1>${s.llmBotAnalyticsReport}</h1>
              <p>${e.site_name} - ${s.weekOfRange(e.week_range)}</p>
            </div>
            <div class="visibility-score-box">
              <h2>${s.aiVisibilityScore}</h2>
              <div class="score-circle" style="background-color: ${l(e.visibility_score.score)};">${e.visibility_score.score}</div>
              <div style="font-size: 14px; opacity: 0.9;">${s.visitsAcrossPages(e.visibility_score.total_visits.toLocaleString(),e.visibility_score.unique_pages)}</div>
              <div class="score-details">
                <div class="score-item">
                  <div class="score-item-value" style="color: ${l(e.visibility_score.breakdown.frequency.score)};">${e.visibility_score.breakdown.frequency.score}</div>
                  <div class="score-item-label">${s.frequency}</div>
                </div>
                <div class="score-item">
                  <div class="score-item-value" style="color: ${l(e.visibility_score.breakdown.visit_type.score)};">${e.visibility_score.breakdown.visit_type.score}</div>
                  <div class="score-item-label">${s.visitTypes}</div>
                </div>
                <div class="score-item">
                  <div class="score-item-value" style="color: ${l(e.visibility_score.breakdown.visit_count.score)};">${e.visibility_score.breakdown.visit_count.score}</div>
                  <div class="score-item-label">${s.volume}</div>
                </div>
                <div class="score-item">
                  <div class="score-item-value" style="color: ${l(e.visibility_score.breakdown.page_status.score)};">${e.visibility_score.breakdown.page_status.score}</div>
                  <div class="score-item-label">${s.health}</div>
                </div>
                <div class="score-item">
                  <div class="score-item-value" style="color: ${l(e.visibility_score.breakdown.url_type.score)};">${e.visibility_score.breakdown.url_type.score}</div>
                  <div class="score-item-label">${s.url}</div>
                </div>
              </div>
            </div>
            <div class="summary">
              <h2>${s.weeklySummary}</h2>
              <p>${s.weeklySummaryBody(e.week_range)}</p>
            </div>
            <h3>${s.botVisitsWeek(e.week_range)}</h3>
            <table>
              <tr><th>${s.botName}</th><th>${s.visits}</th></tr>
              ${e.weekly_stats.map(a=>`
                <tr>
                  <td class="bot-name">${a.bot_name}</td>
                  <td class="visits">${a.visits.toLocaleString()}</td>
                </tr>
              `).join("")}
            </table>
            <h3>${s.allTimeBotVisits}</h3>
            <table>
              <tr><th>${s.botName}</th><th>${s.totalVisits}</th></tr>
              ${e.all_time_stats.map(a=>`
                <tr>
                  <td class="bot-name">${a.bot_name}</td>
                  <td class="visits">${a.visits.toLocaleString()}</td>
                </tr>
              `).join("")}
            </table>
            <div class="footer">
              <p>${s.footerAutomated}</p>
            </div>
          </body>
        </html>
      `,minimal:e=>`
        <!DOCTYPE html>
        <html>
          <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <style>
              * { margin: 0; padding: 0; box-sizing: border-box; }
              body {
                font-family: "Helvetica Neue", Helvetica, Arial, sans-serif;
                line-height: 1.8;
                color: #2c3e50;
                max-width: 600px;
                margin: 0 auto;
                padding: 40px 20px;
                background-color: #f8f9fa;
              }
              .header {
                text-align: center;
                padding-bottom: 30px;
                border-bottom: 3px solid #2c3e50;
                margin-bottom: 30px;
              }
              .header h1 {
                font-size: 32px;
                font-weight: 300;
                color: #2c3e50;
                margin-bottom: 10px;
                letter-spacing: 2px;
              }
              .header p {
                font-size: 14px;
                color: #7f8c8d;
                text-transform: uppercase;
                letter-spacing: 1px;
              }
              .visibility-score {
                text-align: center;
                padding: 30px;
                margin: 30px 0;
                border: 2px solid #2c3e50;
              }
              .visibility-score h2 {
                font-size: 14px;
                font-weight: 400;
                text-transform: uppercase;
                letter-spacing: 2px;
                color: #7f8c8d;
                margin-bottom: 15px;
              }
              .visibility-score .score-value {
                font-size: 64px;
                font-weight: 200;
                color: #2c3e50;
                line-height: 1;
              }
              .visibility-score .score-meta {
                font-size: 12px;
                color: #95a5a6;
                margin-top: 10px;
              }
              .score-breakdown {
                display: flex;
                justify-content: space-between;
                margin-top: 20px;
                padding-top: 20px;
                border-top: 1px solid #ecf0f1;
              }
              .score-breakdown-item {
                text-align: center;
              }
              .score-breakdown-item .value {
                font-size: 20px;
                font-weight: 300;
                color: #2c3e50;
              }
              .score-breakdown-item .label {
                font-size: 10px;
                text-transform: uppercase;
                letter-spacing: 1px;
                color: #95a5a6;
              }
              .section {
                margin: 40px 0;
              }
              .section-title {
                font-size: 18px;
                font-weight: 400;
                color: #34495e;
                margin-bottom: 20px;
                text-transform: uppercase;
                letter-spacing: 1px;
                border-left: 4px solid #2c3e50;
                padding-left: 15px;
              }
              table {
                width: 100%;
                border-collapse: collapse;
                margin: 20px 0;
              }
              th {
                text-align: left;
                padding: 15px 0;
                border-bottom: 2px solid #2c3e50;
                font-weight: 400;
                font-size: 12px;
                text-transform: uppercase;
                letter-spacing: 1px;
                color: #7f8c8d;
              }
              td {
                padding: 15px 0;
                border-bottom: 1px solid #ecf0f1;
              }
              .bot-name {
                font-weight: 500;
                color: #2c3e50;
              }
              .visits {
                color: #34495e;
                font-size: 18px;
              }
              .footer {
                margin-top: 50px;
                padding-top: 30px;
                border-top: 1px solid #ecf0f1;
                text-align: center;
                font-size: 11px;
                color: #95a5a6;
                text-transform: uppercase;
                letter-spacing: 1px;
              }
            </style>
          </head>
          <body>
            <div class="header">
              ${e.company_logo?`
                <div style="margin-bottom: 20px; text-align: center;">
                  <img src="${e.company_logo}" alt="${s.companyLogoAlt}" style="max-height: 40px; max-width: 120px; object-fit: contain;" />
                </div>
              `:""}
              <h1>${s.llmBotAnalytics}</h1>
              <p>${e.site_name} • ${e.week_range}</p>
            </div>
            <div class="visibility-score">
              <h2>${s.aiVisibilityScore}</h2>
              <div class="score-value" style="color: ${l(e.visibility_score.score)};">${e.visibility_score.score}</div>
              <div class="score-meta">${s.visitsPages(e.visibility_score.total_visits.toLocaleString(),e.visibility_score.unique_pages)}</div>
              <div class="score-breakdown">
                <div class="score-breakdown-item">
                  <div class="value" style="color: ${l(e.visibility_score.breakdown.frequency.score)};">${e.visibility_score.breakdown.frequency.score}</div>
                  <div class="label">${s.freq}</div>
                </div>
                <div class="score-breakdown-item">
                  <div class="value" style="color: ${l(e.visibility_score.breakdown.visit_type.score)};">${e.visibility_score.breakdown.visit_type.score}</div>
                  <div class="label">${s.types}</div>
                </div>
                <div class="score-breakdown-item">
                  <div class="value" style="color: ${l(e.visibility_score.breakdown.visit_count.score)};">${e.visibility_score.breakdown.visit_count.score}</div>
                  <div class="label">${s.vol}</div>
                </div>
                <div class="score-breakdown-item">
                  <div class="value" style="color: ${l(e.visibility_score.breakdown.page_status.score)};">${e.visibility_score.breakdown.page_status.score}</div>
                  <div class="label">${s.health}</div>
                </div>
                <div class="score-breakdown-item">
                  <div class="value" style="color: ${l(e.visibility_score.breakdown.url_type.score)};">${e.visibility_score.breakdown.url_type.score}</div>
                  <div class="label">${s.url}</div>
                </div>
              </div>
            </div>
            <div class="section">
              <div class="section-title">${s.weeklyVisits}</div>
              <table>
                <tr>
                  <th>${s.bot}</th>
                  <th style="text-align: right;">${s.visits}</th>
                </tr>
                ${e.weekly_stats.map(a=>`
                  <tr>
                    <td class="bot-name">${a.bot_name}</td>
                    <td class="visits" style="text-align: right;">${a.visits.toLocaleString()}</td>
                  </tr>
                `).join("")}
              </table>
            </div>
            <div class="section">
              <div class="section-title">${s.allTimeTotal}</div>
              <table>
                <tr>
                  <th>${s.bot}</th>
                  <th style="text-align: right;">${s.total}</th>
                </tr>
                ${e.all_time_stats.map(a=>`
                  <tr>
                    <td class="bot-name">${a.bot_name}</td>
                    <td class="visits" style="text-align: right;">${a.visits.toLocaleString()}</td>
                  </tr>
                `).join("")}
              </table>
            </div>
            <div class="footer">
              ${s.productName}
            </div>
          </body>
        </html>
      `,gradient:e=>`
        <!DOCTYPE html>
        <html>
          <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <style>
              * { margin: 0; padding: 0; box-sizing: border-box; }
              body {
                font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
                line-height: 1.6;
                color: #1f2937;
                max-width: 600px;
                margin: 0 auto;
                background-color: #f3f4f6;
              }
              .email-wrap { background: #ffffff; border-radius: 12px; overflow: hidden; margin: 20px; }
              .header {
                background: linear-gradient(135deg, #301630 0%, #512756 20%, #000000 40%, #2B1434 60%, #E276F0 80%, #E7AFE7 100%);
                padding: 32px 28px;
                color: #ffffff;
                text-align: center;
              }
              .header img { max-height: 44px; max-width: 140px; margin-bottom: 16px; object-fit: contain; }
              .header h1 { font-size: 22px; font-weight: 700; margin-bottom: 4px; }
              .header p  { font-size: 13px; opacity: 0.85; }
              .score-card {
                margin: -24px 24px 0;
                background: #ffffff;
                border-radius: 12px;
                box-shadow: 0 4px 24px rgba(0,0,0,0.08);
                padding: 24px;
                text-align: center;
                position: relative;
                z-index: 1;
              }
              .score-card h2 { font-size: 12px; text-transform: uppercase; letter-spacing: 1.5px; color: #9ca3af; margin-bottom: 12px; }
              .score-number { font-size: 52px; font-weight: 800; line-height: 1; }
              .score-meta { font-size: 12px; color: #6b7280; margin-top: 8px; }
              .score-grid { display: flex; justify-content: space-between; margin-top: 18px; padding-top: 18px; border-top: 1px solid #f3f4f6; }
              .score-grid-item { text-align: center; flex: 1; }
              .score-grid-item .val { font-size: 18px; font-weight: 700; }
              .score-grid-item .lbl { font-size: 10px; text-transform: uppercase; letter-spacing: 0.5px; color: #9ca3af; margin-top: 2px; }
              .section { padding: 28px 24px; }
              .section-title {
                font-size: 13px;
                font-weight: 700;
                text-transform: uppercase;
                letter-spacing: 1px;
                color: #a855f7;
                margin-bottom: 16px;
                display: flex;
                align-items: center;
                gap: 8px;
              }
              .section-title::after { content: ''; flex: 1; height: 1px; background: linear-gradient(90deg, #e9d5ff, transparent); }
              table { width: 100%; border-collapse: collapse; }
              th {
                text-align: left;
                padding: 10px 12px;
                font-size: 11px;
                text-transform: uppercase;
                letter-spacing: 0.5px;
                color: #9ca3af;
                border-bottom: 2px solid #f3f4f6;
              }
              td { padding: 12px; border-bottom: 1px solid #f9fafb; font-size: 14px; }
              .bot-name { font-weight: 600; color: #1f2937; }
              .visits { font-weight: 700; color: #7c3aed; text-align: right; }
              th:last-child { text-align: right; }
              .footer {
                background: #f9fafb;
                padding: 20px 24px;
                text-align: center;
                font-size: 11px;
                color: #9ca3af;
              }
              .footer a { color: #a855f7; text-decoration: none; }
            </style>
          </head>
          <body>
            <div class="email-wrap">
              <div class="header">
                ${e.company_logo?`<img src="${e.company_logo}" alt="${s.logoAlt}" />`:""}
                <h1>${s.aiVisibilityReport}</h1>
                <p>${e.site_name} &mdash; ${e.week_range}</p>
              </div>

              <div class="score-card">
                <h2>${s.visibilityScore}</h2>
                <div class="score-number" style="color: ${l(e.visibility_score.score)};">
                  ${e.visibility_score.score}
                </div>
                <div class="score-meta">
                  ${s.visitsAcrossPages(e.visibility_score.total_visits.toLocaleString(),e.visibility_score.unique_pages)}
                </div>
                <div class="score-grid">
                  <div class="score-grid-item">
                    <div class="val" style="color:${l(e.visibility_score.breakdown.frequency.score)}">${e.visibility_score.breakdown.frequency.score}</div>
                    <div class="lbl">${s.freq}</div>
                  </div>
                  <div class="score-grid-item">
                    <div class="val" style="color:${l(e.visibility_score.breakdown.visit_type.score)}">${e.visibility_score.breakdown.visit_type.score}</div>
                    <div class="lbl">${s.types}</div>
                  </div>
                  <div class="score-grid-item">
                    <div class="val" style="color:${l(e.visibility_score.breakdown.visit_count.score)}">${e.visibility_score.breakdown.visit_count.score}</div>
                    <div class="lbl">${s.volume}</div>
                  </div>
                  <div class="score-grid-item">
                    <div class="val" style="color:${l(e.visibility_score.breakdown.page_status.score)}">${e.visibility_score.breakdown.page_status.score}</div>
                    <div class="lbl">${s.health}</div>
                  </div>
                  <div class="score-grid-item">
                    <div class="val" style="color:${l(e.visibility_score.breakdown.url_type.score)}">${e.visibility_score.breakdown.url_type.score}</div>
                    <div class="lbl">${s.url}</div>
                  </div>
                </div>
              </div>

              <div class="section">
                <div class="section-title">${s.weeklyBotVisits}</div>
                <table>
                  <tr><th>${s.bot}</th><th>${s.visits}</th></tr>
                  ${e.weekly_stats.map(a=>`
                    <tr>
                      <td class="bot-name">${a.bot_name}</td>
                      <td class="visits">${a.visits.toLocaleString()}</td>
                    </tr>
                  `).join("")}
                </table>
              </div>

              <div class="section" style="padding-top: 0;">
                <div class="section-title">${s.allTimeStatistics}</div>
                <table>
                  <tr><th>${s.bot}</th><th>${s.total}</th></tr>
                  ${e.all_time_stats.map(a=>`
                    <tr>
                      <td class="bot-name">${a.bot_name}</td>
                      <td class="visits">${a.visits.toLocaleString()}</td>
                    </tr>
                  `).join("")}
                </table>
              </div>

              <div class="footer">
                ${s.poweredBy} <a href="https://llmagnet.com">LLMagnet</a> ${s.aiSeoOptimizer}
              </div>
            </div>
          </body>
        </html>
      `,professional:e=>`
        <!DOCTYPE html>
        <html>
          <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <style>
              * { margin: 0; padding: 0; box-sizing: border-box; }
              body {
                font-family: Georgia, "Times New Roman", serif;
                line-height: 1.7;
                color: #1a1a1a;
                max-width: 650px;
                margin: 0 auto;
                padding: 30px;
                background-color: #ffffff;
                border: 1px solid #e0e0e0;
              }
              .letterhead {
                border-bottom: 3px solid #1a1a1a;
                padding-bottom: 20px;
                margin-bottom: 30px;
              }
              .letterhead h1 {
                font-size: 36px;
                font-weight: 400;
                color: #1a1a1a;
                margin-bottom: 5px;
                letter-spacing: 1px;
              }
              .letterhead .subtitle {
                font-size: 14px;
                color: #666;
                font-style: italic;
              }
              .date {
                text-align: right;
                margin-bottom: 30px;
                color: #666;
                font-size: 14px;
              }
              .intro {
                margin-bottom: 30px;
                font-size: 15px;
                line-height: 1.8;
                color: #333;
              }
              .visibility-section {
                background-color: #f8f8f8;
                border: 2px solid #1a1a1a;
                padding: 25px;
                margin: 30px 0;
              }
              .visibility-section h2 {
                font-size: 18px;
                font-weight: 400;
                color: #1a1a1a;
                margin-bottom: 20px;
                text-align: center;
              }
              .visibility-main {
                text-align: center;
                margin-bottom: 20px;
              }
              .visibility-main .score {
                font-size: 48px;
                font-weight: 600;
                color: #1a1a1a;
              }
              .visibility-main .score-label {
                font-size: 12px;
                color: #666;
                font-style: italic;
              }
              .visibility-breakdown {
                display: flex;
                justify-content: space-between;
                border-top: 1px solid #e0e0e0;
                padding-top: 15px;
              }
              .breakdown-item {
                text-align: center;
                flex: 1;
              }
              .breakdown-item .value {
                font-size: 18px;
                font-weight: 600;
                color: #1a1a1a;
              }
              .breakdown-item .label {
                font-size: 11px;
                color: #666;
              }
              .report-section {
                margin: 35px 0;
              }
              .report-section h2 {
                font-size: 22px;
                font-weight: 400;
                color: #1a1a1a;
                margin-bottom: 20px;
                border-bottom: 2px solid #1a1a1a;
                padding-bottom: 8px;
              }
              table {
                width: 100%;
                border-collapse: collapse;
                margin: 25px 0;
                font-size: 14px;
              }
              th {
                background-color: #1a1a1a;
                color: white;
                padding: 12px 15px;
                text-align: left;
                font-weight: 400;
                font-size: 13px;
                letter-spacing: 0.5px;
              }
              td {
                padding: 12px 15px;
                border-bottom: 1px solid #e0e0e0;
              }
              tr:last-child td { border-bottom: 2px solid #1a1a1a; }
              .bot-name {
                font-weight: 500;
                color: #1a1a1a;
              }
              .visits {
                font-weight: 600;
                color: #1a1a1a;
              }
              .closing {
                margin-top: 40px;
                font-size: 14px;
                line-height: 1.8;
                color: #333;
              }
              .signature {
                margin-top: 30px;
                padding-top: 20px;
                border-top: 1px solid #e0e0e0;
                font-size: 12px;
                color: #666;
                font-style: italic;
              }
            </style>
          </head>
          <body>
            <div class="letterhead">
              ${e.company_logo?`
                <div style="margin-bottom: 20px;">
                  <img src="${e.company_logo}" alt="${s.companyLogoAlt}" style="max-height: 60px; max-width: 180px; object-fit: contain;" />
                </div>
              `:""}
              <h1>${s.llmBotAnalyticsReport}</h1>
              <div class="subtitle">${e.site_name}</div>
            </div>
            <div class="date">${s.weekOfRange(e.week_range)}</div>
            <div class="intro">
              ${s.dearAdministrator}<br><br>
              ${s.introLetter}
            </div>
            <div class="visibility-section">
              <h2>${s.aiVisibilityScore}</h2>
              <div class="visibility-main">
                <div class="score" style="color: ${l(e.visibility_score.score)};">${e.visibility_score.score}</div>
                <div class="score-label">${s.totalVisitsAcrossPages(e.visibility_score.total_visits.toLocaleString(),e.visibility_score.unique_pages)}</div>
              </div>
              <div class="visibility-breakdown">
                <div class="breakdown-item">
                  <div class="value" style="color: ${l(e.visibility_score.breakdown.frequency.score)};">${e.visibility_score.breakdown.frequency.score}</div>
                  <div class="label">${s.frequency}</div>
                </div>
                <div class="breakdown-item">
                  <div class="value" style="color: ${l(e.visibility_score.breakdown.visit_type.score)};">${e.visibility_score.breakdown.visit_type.score}</div>
                  <div class="label">${s.visitTypes}</div>
                </div>
                <div class="breakdown-item">
                  <div class="value" style="color: ${l(e.visibility_score.breakdown.visit_count.score)};">${e.visibility_score.breakdown.visit_count.score}</div>
                  <div class="label">${s.volume}</div>
                </div>
                <div class="breakdown-item">
                  <div class="value" style="color: ${l(e.visibility_score.breakdown.page_status.score)};">${e.visibility_score.breakdown.page_status.score}</div>
                  <div class="label">${s.health}</div>
                </div>
                <div class="breakdown-item">
                  <div class="value" style="color: ${l(e.visibility_score.breakdown.url_type.score)};">${e.visibility_score.breakdown.url_type.score}</div>
                  <div class="label">${s.url}</div>
                </div>
              </div>
            </div>
            <div class="report-section">
              <h2>${s.weeklyPerformance}</h2>
              <table>
                <tr>
                  <th>${s.botName}</th>
                  <th style="text-align: right;">${s.visits}</th>
                </tr>
                ${e.weekly_stats.map(a=>`
                  <tr>
                    <td class="bot-name">${a.bot_name}</td>
                    <td class="visits" style="text-align: right;">${a.visits.toLocaleString()}</td>
                  </tr>
                `).join("")}
              </table>
            </div>
            <div class="report-section">
              <h2>${s.cumulativeStats}</h2>
              <table>
                <tr>
                  <th>${s.botName}</th>
                  <th style="text-align: right;">${s.totalVisits}</th>
                </tr>
                ${e.all_time_stats.map(a=>`
                  <tr>
                    <td class="bot-name">${a.bot_name}</td>
                    <td class="visits" style="text-align: right;">${a.visits.toLocaleString()}</td>
                  </tr>
                `).join("")}
              </table>
            </div>
            <div class="closing">
              ${s.closingLetter}
            </div>
            <div class="signature">
              ${s.respectfully}<br>
              ${s.productName}<br>
              ${s.automatedReporting}
            </div>
          </body>
        </html>
      `};return d[r]||d.classic};return c.useEffect(()=>{const s=Q(w)(X),d=new Blob([s],{type:"text/html"}),e=URL.createObjectURL(d);return I(e),()=>{URL.revokeObjectURL(e)}},[w,g,p]),o.jsx("div",{className:"wrap",style:{maxWidth:"1200px",margin:"auto",paddingTop:"1.5rem",paddingLeft:"1.5rem",paddingRight:"1.5rem"},children:o.jsxs("div",{className:"grid grid-cols-1 lg:grid-cols-2 gap-6",children:[o.jsxs("div",{className:"bg-white p-6",style:{boxShadow:"0px 5.4px 10.79px 0px rgba(0, 0, 0, 0.03)"},children:[o.jsxs("div",{className:"flex items-center gap-2 mb-6",children:[o.jsx("h2",{className:"text-xl font-semibold text-gray-900",children:t("Email Report Settings",i)}),!n&&o.jsxs("a",{href:R,className:"inline-flex items-center gap-1 text-xs py-0.5 px-2 bg-gradient-to-r from-purple-500 to-pink-500 text-white rounded-full hover:opacity-90 hover:text-white transition-opacity no-underline",children:[o.jsx("svg",{className:"w-3 h-3",fill:"none",viewBox:"0 0 24 24",stroke:"currentColor",children:o.jsx("path",{strokeLinecap:"round",strokeLinejoin:"round",strokeWidth:2,d:"M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"})}),t("Premium",i)]})]}),!n&&!F&&o.jsxs("div",{className:"mb-6 flex items-start gap-2 rounded-md border border-purple-100 bg-purple-50 px-4 py-3",children:[o.jsx("svg",{className:"mt-0.5 h-4 w-4 flex-shrink-0 text-purple-500",fill:"none",viewBox:"0 0 24 24",stroke:"currentColor",children:o.jsx("path",{strokeLinecap:"round",strokeLinejoin:"round",strokeWidth:2,d:"M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"})}),o.jsxs("p",{className:"text-sm text-purple-800",children:[t("Scheduled email reports are a premium feature. Preview the settings below and",i)," ",o.jsx("a",{href:R,className:"font-semibold text-purple-700 underline hover:text-purple-800",children:t("upgrade",i)})," ",t("to enable them.",i)]})]}),F?o.jsx(ee,{}):o.jsxs("div",{className:"flex flex-col gap-6",children:[o.jsxs("div",{children:[o.jsx("label",{htmlFor:"report-email",className:"block text-base font-medium text-gray-800 mb-2",children:t("Report Recipients",i)}),o.jsx("p",{className:"text-sm text-gray-500 mb-3",children:t("Add multiple email addresses separated by commas (e.g., admin@example.com, team@example.com)",i)}),o.jsx("input",{id:"report-email",type:"text",value:x,onChange:r=>h(r.target.value),disabled:!n,readOnly:!n,className:"w-full rounded border-solid bg-white px-3 py-2 text-sm !border !border-gray-300 focus:border-purple-500 focus:outline-none focus:ring-2 focus:ring-purple-500 disabled:cursor-not-allowed disabled:!bg-gray-100 disabled:text-gray-500",placeholder:"admin@example.com, team@example.com"})]}),o.jsxs("div",{className:"grid grid-cols-2 gap-4",children:[o.jsxs("div",{children:[o.jsx("label",{htmlFor:"report-frequency",className:"block text-base font-medium text-gray-800 mb-2",children:t("Report Frequency",i)}),o.jsxs("select",{id:"report-frequency",value:S,onChange:r=>E(r.target.value),disabled:!n,className:"w-full rounded border-solid bg-white px-3 py-2 text-sm !border !border-gray-300 focus:border-purple-500 focus:outline-none focus:ring-2 focus:ring-purple-500 disabled:cursor-not-allowed disabled:!bg-gray-100 disabled:text-gray-500",children:[o.jsx("option",{value:"daily",children:t("Daily",i)}),o.jsx("option",{value:"weekly",children:t("Weekly",i)}),o.jsx("option",{value:"monthly",children:t("Monthly",i)}),o.jsx("option",{value:"quarterly",children:t("Quarterly",i)})]})]}),o.jsxs("div",{children:[o.jsx("label",{htmlFor:"report-time",className:"block text-base font-medium text-gray-800 mb-2",children:t("Send Time",i)}),o.jsx("input",{id:"report-time",type:"time",value:C,onChange:r=>V(r.target.value),disabled:!n,className:"w-full rounded border-solid bg-white px-3 py-2 text-sm !border !border-gray-300 focus:border-purple-500 focus:outline-none focus:ring-2 focus:ring-purple-500 disabled:cursor-not-allowed disabled:!bg-gray-100 disabled:text-gray-500"})]})]}),o.jsxs("div",{children:[o.jsxs("div",{className:"flex items-center gap-2 mb-2",children:[o.jsx("label",{className:"block text-base font-medium text-gray-800",children:t("Company Logo",i)}),!p&&o.jsxs("a",{href:"/wp-admin/admin.php?page=llmagnet-ai-seo-optimizer-pricing",className:"inline-flex items-center gap-1 text-xs py-0.5 px-2 bg-gradient-to-r from-purple-500 to-pink-500 text-white rounded-full hover:opacity-90 hover:text-white transition-opacity no-underline",children:[o.jsx("svg",{className:"w-3 h-3",fill:"none",viewBox:"0 0 24 24",stroke:"currentColor",children:o.jsx("path",{strokeLinecap:"round",strokeLinejoin:"round",strokeWidth:2,d:"M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"})}),t("Enterprise",i)]})]}),o.jsx("p",{className:"text-sm text-gray-500 mb-3",children:t("Add your company logo to email reports. Available for Enterprise users only.",i)}),p?o.jsx("div",{className:"flex items-center gap-4",children:g?o.jsxs("div",{className:"flex items-center gap-3",children:[o.jsx("div",{className:"w-16 h-16 border border-gray-200 rounded-lg overflow-hidden bg-gray-50 flex items-center justify-center",children:o.jsx("img",{src:g.url,alt:t("Company Logo",i),className:"max-w-full max-h-full object-contain"})}),o.jsxs("div",{className:"flex flex-col gap-2",children:[o.jsx("button",{onClick:U,className:"text-sm text-purple-600 hover:text-purple-700 font-medium",children:t("Change Logo",i)}),o.jsx("button",{onClick:D,className:"text-sm text-red-500 hover:text-red-600",children:t("Remove",i)})]})]}):o.jsxs("button",{onClick:U,className:"inline-flex items-center gap-2 px-4 py-2 border-2 border-dashed border-gray-300 rounded-lg text-sm text-gray-600 hover:border-purple-400 hover:text-purple-600 transition-colors",children:[o.jsx("svg",{className:"w-5 h-5",fill:"none",viewBox:"0 0 24 24",stroke:"currentColor",children:o.jsx("path",{strokeLinecap:"round",strokeLinejoin:"round",strokeWidth:2,d:"M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"})}),t("Select Logo",i)]})}):o.jsxs("div",{className:"flex items-center gap-2 px-4 py-3 bg-gray-50 rounded-lg border border-gray-200",children:[o.jsx("svg",{className:"w-5 h-5 text-gray-400",fill:"none",viewBox:"0 0 24 24",stroke:"currentColor",children:o.jsx("path",{strokeLinecap:"round",strokeLinejoin:"round",strokeWidth:2,d:"M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"})}),o.jsx("span",{className:"text-sm text-gray-500",children:t("Upgrade to Enterprise to add your company logo",i)})]})]}),o.jsxs("div",{className:"border-t border-gray-100 pt-6",children:[o.jsx("h3",{className:"text-base font-medium text-gray-800 mb-2",children:t("Event alerts (opt-in)",i)}),o.jsx("p",{className:"text-sm text-gray-500 mb-4",children:t("Immediate emails when notable AI traffic events occur. Uses the report recipients above.",i)}),o.jsxs("div",{className:`space-y-3 ${n?"":"opacity-60"}`,children:[o.jsxs("label",{className:"flex items-start gap-3 text-sm text-gray-700",children:[o.jsx("input",{type:"checkbox",className:"mt-1 disabled:cursor-not-allowed",checked:k.product_crawled,disabled:!n,onChange:r=>$(s=>({...s,product_crawled:r.target.checked}))}),o.jsx("span",{children:t("New product crawled within an hour of publish",i)})]}),o.jsxs("label",{className:"flex items-start gap-3 text-sm text-gray-700",children:[o.jsx("input",{type:"checkbox",className:"mt-1 disabled:cursor-not-allowed",checked:k.traffic_drop,disabled:!n,onChange:r=>$(s=>({...s,traffic_drop:r.target.checked}))}),o.jsx("span",{children:t("Bot traffic drops more than 40% week-over-week",i)})]}),o.jsxs("label",{className:"flex items-start gap-3 text-sm text-gray-700",children:[o.jsx("input",{type:"checkbox",className:"mt-1 disabled:cursor-not-allowed",checked:k.new_bot_detected,disabled:!n,onChange:r=>$(s=>({...s,new_bot_detected:r.target.checked}))}),o.jsx("span",{children:t("A new AI bot type is detected on your site",i)})]})]})]}),o.jsxs("div",{className:"pt-4",children:[n?o.jsx(j,{onClick:G,disabled:z,variant:"default",size:"lg",children:z?t("Saving...",i):t("Save Settings",i)}):o.jsx(W,{message:t("Saving email report settings is a premium feature. Upgrade to schedule automated reports.",i),children:o.jsx(j,{disabled:!0,variant:"default",size:"lg","aria-disabled":"true",children:t("Save Settings",i)})}),L&&o.jsx("p",{className:`mt-2 text-sm ${L.type==="success"?"text-green-600":"text-red-600"}`,children:L.text})]}),o.jsxs("div",{className:"border-t border-gray-100 pt-6",children:[o.jsx("h3",{className:"text-base font-medium text-gray-800 mb-2",children:t("Send Report Now",i)}),o.jsx("p",{className:"text-sm text-gray-500 mb-4",children:t("Send an analytics report immediately to the recipients above.",i)}),o.jsxs("div",{className:"flex flex-col items-start",children:[n?o.jsx(j,{onClick:J,disabled:T,variant:"default",size:"lg",children:T?t("Sending...",i):t("Send Analytics Report Now",i)}):o.jsx(W,{message:t("Sending analytics reports is a premium feature. Upgrade to send reports to your inbox.",i),children:o.jsx(j,{disabled:!0,variant:"default",size:"lg","aria-disabled":"true",children:t("Send Analytics Report Now",i)})}),A&&o.jsx("div",{className:`mt-3 p-3 rounded text-sm ${A.type==="success"?"bg-green-50 text-green-700":"bg-red-50 text-red-700"}`,children:A.text})]})]})]})]}),o.jsxs("div",{className:"bg-white p-6",style:{boxShadow:"0px 5.4px 10.79px 0px rgba(0, 0, 0, 0.03)"},children:[o.jsxs("div",{className:"flex justify-between items-center mb-6",children:[o.jsx("h2",{className:"text-xl font-semibold text-gray-900",children:t("Email Template",i)}),o.jsxs("div",{className:"flex items-center gap-2",children:[o.jsx("label",{htmlFor:"template-select",className:"text-sm text-gray-600",children:t("Template:",i)}),o.jsxs("select",{id:"template-select",value:w,onChange:r=>Y(r.target.value),className:"rounded border-solid bg-white px-3 py-1.5 text-sm !border !border-gray-300 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-500",children:[o.jsx("option",{value:"classic",children:t("Classic",i)}),o.jsx("option",{value:"minimal",children:t("Minimal",i)}),o.jsx("option",{value:"gradient",children:t("Gradient",i)}),o.jsx("option",{value:"professional",children:t("Professional",i)})]})]})]}),o.jsx("div",{className:"rounded overflow-hidden bg-white border border-gray-200",style:{height:"600px"},children:q?o.jsx("iframe",{src:q,className:"w-full h-full border-0",title:t("Email Preview",i),sandbox:"allow-same-origin",style:{minHeight:"600px"}}):o.jsx("div",{className:"flex items-center justify-center h-full",children:o.jsx("p",{className:"text-gray-500",children:t("Loading email preview...",i)})})})]})]})})}te("llmagnetReportsData","Reports");function de(){var b;const{data:m}=ie("llmagnetReportsData");if(!m)return o.jsx("div",{className:"p-4 text-red-600",children:t("Reports data not found.","llmagnet-llm-txt-generator")});const v=((b=window.wpApiSettings)==null?void 0:b.root)||"",_="llm-analytics/v1";return o.jsx("div",{className:"llms-reports-react-app",style:{position:"relative",backgroundColor:"#F0F0F1"},children:o.jsx(se,{apiRoot:v,apiNamespace:_,isPremium:m.planData.plan_name!=="free"||m.planData.is_trial,planData:m.planData})})}export{de as ReportsApp};
