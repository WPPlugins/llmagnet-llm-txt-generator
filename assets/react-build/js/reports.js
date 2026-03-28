import{r as l,j as t,F as W,s as B,i as H,R as k,S as I,d as G}from"./index-029414b5.js";function D({apiRoot:p,apiNamespace:m,isPremium:u=!1,planData:n}){const d=n?n.plan_name!=="free"||n.is_trial:u,b=(n==null?void 0:n.plan_name)==="enterprise",[x,f]=l.useState(""),[g,w]=l.useState("weekly"),[j,z]=l.useState("09:00"),[a,$]=l.useState(null),[S,R]=l.useState(!1),[N,v]=l.useState(null),[_,T]=l.useState(!1),[L,h]=l.useState(null),[E,A]=l.useState(""),[y,C]=l.useState("classic");l.useEffect(()=>{d&&(async()=>{var o;try{const e=await fetch(`${p}${m}/report-email`,{headers:{"X-WP-Nonce":((o=window.wpApiSettings)==null?void 0:o.nonce)||""}});if(e.ok){const i=await e.json();i.email&&f(i.email),i.template&&C(i.template),i.frequency&&w(i.frequency),i.send_time&&z(i.send_time),i.company_logo&&$(i.company_logo)}}catch(e){console.error("Error fetching report settings:",e)}})()},[d,p,m]);const q=async()=>{var s;if(!S){R(!0),v(null);try{const o=await fetch(`${p}${m}/report-email`,{method:"POST",headers:{"Content-Type":"application/json","X-WP-Nonce":((s=window.wpApiSettings)==null?void 0:s.nonce)||""},body:JSON.stringify({email:x,template:y,frequency:g,send_time:j,company_logo:a})});if(!o.ok)throw new Error(`Error: ${o.status}`);const e=await o.json();e.success?(W(g,y,!!a),B({has_email_reports:!!x}),v({type:"success",text:"Report settings saved successfully."})):v({type:"error",text:e.message||"Failed to save settings."})}catch(o){console.error("Error saving report settings:",o),v({type:"error",text:"Failed to save settings. Please try again."})}finally{R(!1),setTimeout(()=>{v(null)},3e3)}}},P=()=>{var o;if(!b)return;const s=(o=window.wp)==null?void 0:o.media({title:"Select Company Logo",button:{text:"Use this logo"},multiple:!1,library:{type:"image"}});s.on("select",()=>{const e=s.state().get("selection").first().toJSON();$({id:e.id,url:e.url})}),s.open()},V=()=>{$(null)},F=async s=>{var o;C(s);try{await fetch(`${p}${m}/report-email`,{method:"POST",headers:{"Content-Type":"application/json","X-WP-Nonce":((o=window.wpApiSettings)==null?void 0:o.nonce)||""},body:JSON.stringify({email:x,template:s,frequency:g,send_time:j,company_logo:a})})}catch(e){console.error("Error saving template:",e)}},M=async()=>{var s;if(!_){T(!0),h(null);try{const o=await fetch(`${p}${m}/send-report`,{method:"POST",headers:{"Content-Type":"application/json","X-WP-Nonce":((s=window.wpApiSettings)==null?void 0:s.nonce)||""}});if(!o.ok)throw new Error(`Error: ${o.status}`);const e=await o.json();e.success?h({type:"success",text:"Analytics report has been sent to your email."}):h({type:"error",text:e.message||"Failed to send analytics report."})}catch(o){console.error("Error sending report:",o),h({type:"error",text:"Failed to send analytics report. Please try again later."})}finally{T(!1),setTimeout(()=>{h(null)},5e3)}}};if(!d)return t.jsxs("div",{className:"wrap",children:[t.jsx("h1",{className:"text-2xl font-semibold text-gray-900 mb-4",children:"Analytics Reports"}),t.jsx("div",{className:"bg-white border border-gray-200 shadow-sm p-6 rounded-md",children:t.jsx("p",{className:"text-gray-600",children:"Analytics Reports is a premium feature. Please upgrade to access this functionality."})})]});const O={site_name:"My Website",week_range:"Jan 15 - Jan 21, 2024",company_logo:b&&(a!=null&&a.url)?a.url:null,weekly_stats:[{bot_name:"ChatGPT",visits:1250},{bot_name:"Claude",visits:890},{bot_name:"Perplexity",visits:645},{bot_name:"Gemini",visits:432},{bot_name:"Grok",visits:321}],all_time_stats:[{bot_name:"ChatGPT",visits:15230},{bot_name:"Claude",visits:10890},{bot_name:"Perplexity",visits:7645},{bot_name:"Gemini",visits:5432},{bot_name:"Grok",visits:3321}],visibility_score:{score:72,total_visits:3538,unique_pages:24,breakdown:{frequency:{score:85,weight:25,label:"Crawl Frequency"},visit_type:{score:68,weight:20,label:"Visit Types"},visit_count:{score:75,weight:25,label:"Visit Volume"},page_status:{score:90,weight:15,label:"Page Health"},url_type:{score:55,weight:15,label:"URL Structure"}}}},r=s=>s>=75?"#22c55e":s>=50?"#eab308":"#ef4444",U=s=>{const o={classic:e=>`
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
                  <img src="${e.company_logo}" alt="Company Logo" style="max-height: 50px; max-width: 150px; object-fit: contain;" />
                </div>
              `:""}
              <h1>LLM Bot Analytics Report</h1>
              <p>${e.site_name} - Week of ${e.week_range}</p>
            </div>
            <div class="visibility-score-box">
              <h2>AI Visibility Score</h2>
              <div class="score-circle" style="background-color: ${r(e.visibility_score.score)};">${e.visibility_score.score}</div>
              <div style="font-size: 14px; opacity: 0.9;">${e.visibility_score.total_visits.toLocaleString()} visits across ${e.visibility_score.unique_pages} pages</div>
              <div class="score-details">
                <div class="score-item">
                  <div class="score-item-value" style="color: ${r(e.visibility_score.breakdown.frequency.score)};">${e.visibility_score.breakdown.frequency.score}</div>
                  <div class="score-item-label">Frequency</div>
                </div>
                <div class="score-item">
                  <div class="score-item-value" style="color: ${r(e.visibility_score.breakdown.visit_type.score)};">${e.visibility_score.breakdown.visit_type.score}</div>
                  <div class="score-item-label">Visit Types</div>
                </div>
                <div class="score-item">
                  <div class="score-item-value" style="color: ${r(e.visibility_score.breakdown.visit_count.score)};">${e.visibility_score.breakdown.visit_count.score}</div>
                  <div class="score-item-label">Volume</div>
                </div>
                <div class="score-item">
                  <div class="score-item-value" style="color: ${r(e.visibility_score.breakdown.page_status.score)};">${e.visibility_score.breakdown.page_status.score}</div>
                  <div class="score-item-label">Health</div>
                </div>
                <div class="score-item">
                  <div class="score-item-value" style="color: ${r(e.visibility_score.breakdown.url_type.score)};">${e.visibility_score.breakdown.url_type.score}</div>
                  <div class="score-item-label">URL</div>
                </div>
              </div>
            </div>
            <div class="summary">
              <h2>Weekly Summary</h2>
              <p>This report shows LLM bot visits to your website during the week of ${e.week_range}.</p>
            </div>
            <h3>Bot Visits for the Week of ${e.week_range}</h3>
            <table>
              <tr><th>Bot Name</th><th>Visits</th></tr>
              ${e.weekly_stats.map(i=>`
                <tr>
                  <td class="bot-name">${i.bot_name}</td>
                  <td class="visits">${i.visits.toLocaleString()}</td>
                </tr>
              `).join("")}
            </table>
            <h3>All-Time Bot Visits</h3>
            <table>
              <tr><th>Bot Name</th><th>Total Visits</th></tr>
              ${e.all_time_stats.map(i=>`
                <tr>
                  <td class="bot-name">${i.bot_name}</td>
                  <td class="visits">${i.visits.toLocaleString()}</td>
                </tr>
              `).join("")}
            </table>
            <div class="footer">
              <p>This is an automated report generated by LLMagnet AI SEO Optimizer.</p>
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
                  <img src="${e.company_logo}" alt="Company Logo" style="max-height: 40px; max-width: 120px; object-fit: contain;" />
                </div>
              `:""}
              <h1>LLM Bot Analytics</h1>
              <p>${e.site_name} • ${e.week_range}</p>
            </div>
            <div class="visibility-score">
              <h2>AI Visibility Score</h2>
              <div class="score-value" style="color: ${r(e.visibility_score.score)};">${e.visibility_score.score}</div>
              <div class="score-meta">${e.visibility_score.total_visits.toLocaleString()} visits • ${e.visibility_score.unique_pages} pages</div>
              <div class="score-breakdown">
                <div class="score-breakdown-item">
                  <div class="value" style="color: ${r(e.visibility_score.breakdown.frequency.score)};">${e.visibility_score.breakdown.frequency.score}</div>
                  <div class="label">Freq</div>
                </div>
                <div class="score-breakdown-item">
                  <div class="value" style="color: ${r(e.visibility_score.breakdown.visit_type.score)};">${e.visibility_score.breakdown.visit_type.score}</div>
                  <div class="label">Types</div>
                </div>
                <div class="score-breakdown-item">
                  <div class="value" style="color: ${r(e.visibility_score.breakdown.visit_count.score)};">${e.visibility_score.breakdown.visit_count.score}</div>
                  <div class="label">Vol</div>
                </div>
                <div class="score-breakdown-item">
                  <div class="value" style="color: ${r(e.visibility_score.breakdown.page_status.score)};">${e.visibility_score.breakdown.page_status.score}</div>
                  <div class="label">Health</div>
                </div>
                <div class="score-breakdown-item">
                  <div class="value" style="color: ${r(e.visibility_score.breakdown.url_type.score)};">${e.visibility_score.breakdown.url_type.score}</div>
                  <div class="label">URL</div>
                </div>
              </div>
            </div>
            <div class="section">
              <div class="section-title">Weekly Visits</div>
              <table>
                <tr>
                  <th>Bot</th>
                  <th style="text-align: right;">Visits</th>
                </tr>
                ${e.weekly_stats.map(i=>`
                  <tr>
                    <td class="bot-name">${i.bot_name}</td>
                    <td class="visits" style="text-align: right;">${i.visits.toLocaleString()}</td>
                  </tr>
                `).join("")}
              </table>
            </div>
            <div class="section">
              <div class="section-title">All-Time Total</div>
              <table>
                <tr>
                  <th>Bot</th>
                  <th style="text-align: right;">Total</th>
                </tr>
                ${e.all_time_stats.map(i=>`
                  <tr>
                    <td class="bot-name">${i.bot_name}</td>
                    <td class="visits" style="text-align: right;">${i.visits.toLocaleString()}</td>
                  </tr>
                `).join("")}
              </table>
            </div>
            <div class="footer">
              LLMagnet AI SEO Optimizer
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
                  <img src="${e.company_logo}" alt="Company Logo" style="max-height: 60px; max-width: 180px; object-fit: contain;" />
                </div>
              `:""}
              <h1>LLM Bot Analytics Report</h1>
              <div class="subtitle">${e.site_name}</div>
            </div>
            <div class="date">Week of ${e.week_range}</div>
            <div class="intro">
              Dear Administrator,<br><br>
              Please find below the comprehensive analytics report for LLM bot visits to your website. This report covers your AI Visibility Score, weekly performance metrics, and cumulative all-time statistics.
            </div>
            <div class="visibility-section">
              <h2>AI Visibility Score</h2>
              <div class="visibility-main">
                <div class="score" style="color: ${r(e.visibility_score.score)};">${e.visibility_score.score}</div>
                <div class="score-label">${e.visibility_score.total_visits.toLocaleString()} total visits across ${e.visibility_score.unique_pages} pages</div>
              </div>
              <div class="visibility-breakdown">
                <div class="breakdown-item">
                  <div class="value" style="color: ${r(e.visibility_score.breakdown.frequency.score)};">${e.visibility_score.breakdown.frequency.score}</div>
                  <div class="label">Frequency</div>
                </div>
                <div class="breakdown-item">
                  <div class="value" style="color: ${r(e.visibility_score.breakdown.visit_type.score)};">${e.visibility_score.breakdown.visit_type.score}</div>
                  <div class="label">Visit Types</div>
                </div>
                <div class="breakdown-item">
                  <div class="value" style="color: ${r(e.visibility_score.breakdown.visit_count.score)};">${e.visibility_score.breakdown.visit_count.score}</div>
                  <div class="label">Volume</div>
                </div>
                <div class="breakdown-item">
                  <div class="value" style="color: ${r(e.visibility_score.breakdown.page_status.score)};">${e.visibility_score.breakdown.page_status.score}</div>
                  <div class="label">Health</div>
                </div>
                <div class="breakdown-item">
                  <div class="value" style="color: ${r(e.visibility_score.breakdown.url_type.score)};">${e.visibility_score.breakdown.url_type.score}</div>
                  <div class="label">URL</div>
                </div>
              </div>
            </div>
            <div class="report-section">
              <h2>Weekly Performance Metrics</h2>
              <table>
                <tr>
                  <th>Bot Name</th>
                  <th style="text-align: right;">Visits</th>
                </tr>
                ${e.weekly_stats.map(i=>`
                  <tr>
                    <td class="bot-name">${i.bot_name}</td>
                    <td class="visits" style="text-align: right;">${i.visits.toLocaleString()}</td>
                  </tr>
                `).join("")}
              </table>
            </div>
            <div class="report-section">
              <h2>Cumulative Statistics</h2>
              <table>
                <tr>
                  <th>Bot Name</th>
                  <th style="text-align: right;">Total Visits</th>
                </tr>
                ${e.all_time_stats.map(i=>`
                  <tr>
                    <td class="bot-name">${i.bot_name}</td>
                    <td class="visits" style="text-align: right;">${i.visits.toLocaleString()}</td>
                  </tr>
                `).join("")}
              </table>
            </div>
            <div class="closing">
              Should you require any additional information or have questions regarding this report, please do not hesitate to contact us.
            </div>
            <div class="signature">
              Respectfully,<br>
              LLMagnet AI SEO Optimizer<br>
              Automated Reporting System
            </div>
          </body>
        </html>
      `};return o[s]||o.classic};return l.useEffect(()=>{const o=U(y)(O),e=new Blob([o],{type:"text/html"}),i=URL.createObjectURL(e);return A(i),()=>{URL.revokeObjectURL(i)}},[y,a,b]),t.jsx("div",{className:"wrap",style:{maxWidth:"1200px",margin:"auto",paddingTop:"1.5rem",paddingLeft:"1.5rem",paddingRight:"1.5rem"},children:t.jsxs("div",{className:"grid grid-cols-1 lg:grid-cols-2 gap-6",children:[t.jsxs("div",{className:"bg-white p-6",style:{boxShadow:"0px 5.4px 10.79px 0px rgba(0, 0, 0, 0.03)"},children:[t.jsx("h2",{className:"text-xl font-semibold text-gray-900 mb-6",children:"Email Report Settings"}),t.jsxs("div",{className:"flex flex-col gap-6",children:[t.jsxs("div",{children:[t.jsx("label",{htmlFor:"report-email",className:"block text-base font-medium text-gray-800 mb-2",children:"Report Recipients"}),t.jsx("p",{className:"text-sm text-gray-500 mb-3",children:"Add multiple email addresses separated by commas (e.g., admin@example.com, team@example.com)"}),t.jsx("input",{id:"report-email",type:"text",value:x,onChange:s=>f(s.target.value),className:"w-full px-3 py-2 border border-gray-300 rounded focus:outline-none focus:ring-2 focus:ring-purple-500 focus:border-purple-500 text-sm",placeholder:"admin@example.com, team@example.com"})]}),t.jsxs("div",{className:"grid grid-cols-2 gap-4",children:[t.jsxs("div",{children:[t.jsx("label",{htmlFor:"report-frequency",className:"block text-base font-medium text-gray-800 mb-2",children:"Report Frequency"}),t.jsxs("select",{id:"report-frequency",value:g,onChange:s=>w(s.target.value),className:"w-full px-3 py-2 border border-gray-300 rounded focus:outline-none focus:ring-2 focus:ring-purple-500 focus:border-purple-500 text-sm",children:[t.jsx("option",{value:"daily",children:"Daily"}),t.jsx("option",{value:"weekly",children:"Weekly"}),t.jsx("option",{value:"monthly",children:"Monthly"}),t.jsx("option",{value:"quarterly",children:"Quarterly"})]})]}),t.jsxs("div",{children:[t.jsx("label",{htmlFor:"report-time",className:"block text-base font-medium text-gray-800 mb-2",children:"Send Time"}),t.jsx("input",{id:"report-time",type:"time",value:j,onChange:s=>z(s.target.value),className:"w-full px-3 py-2 border border-gray-300 rounded focus:outline-none focus:ring-2 focus:ring-purple-500 focus:border-purple-500 text-sm"})]})]}),t.jsxs("div",{children:[t.jsxs("div",{className:"flex items-center gap-2 mb-2",children:[t.jsx("label",{className:"block text-base font-medium text-gray-800",children:"Company Logo"}),!b&&t.jsxs("a",{href:"/wp-admin/admin.php?page=llmagnet-ai-seo-optimizer-pricing",className:"inline-flex items-center gap-1 text-xs py-0.5 px-2 bg-gradient-to-r from-purple-500 to-pink-500 text-white rounded-full hover:opacity-90 hover:text-white transition-opacity no-underline",children:[t.jsx("svg",{className:"w-3 h-3",fill:"none",viewBox:"0 0 24 24",stroke:"currentColor",children:t.jsx("path",{strokeLinecap:"round",strokeLinejoin:"round",strokeWidth:2,d:"M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"})}),"Enterprise"]})]}),t.jsx("p",{className:"text-sm text-gray-500 mb-3",children:"Add your company logo to email reports. Available for Enterprise users only."}),b?t.jsx("div",{className:"flex items-center gap-4",children:a?t.jsxs("div",{className:"flex items-center gap-3",children:[t.jsx("div",{className:"w-16 h-16 border border-gray-200 rounded-lg overflow-hidden bg-gray-50 flex items-center justify-center",children:t.jsx("img",{src:a.url,alt:"Company Logo",className:"max-w-full max-h-full object-contain"})}),t.jsxs("div",{className:"flex flex-col gap-2",children:[t.jsx("button",{onClick:P,className:"text-sm text-purple-600 hover:text-purple-700 font-medium",children:"Change Logo"}),t.jsx("button",{onClick:V,className:"text-sm text-red-500 hover:text-red-600",children:"Remove"})]})]}):t.jsxs("button",{onClick:P,className:"inline-flex items-center gap-2 px-4 py-2 border-2 border-dashed border-gray-300 rounded-lg text-sm text-gray-600 hover:border-purple-400 hover:text-purple-600 transition-colors",children:[t.jsx("svg",{className:"w-5 h-5",fill:"none",viewBox:"0 0 24 24",stroke:"currentColor",children:t.jsx("path",{strokeLinecap:"round",strokeLinejoin:"round",strokeWidth:2,d:"M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"})}),"Select Logo"]})}):t.jsxs("div",{className:"flex items-center gap-2 px-4 py-3 bg-gray-50 rounded-lg border border-gray-200",children:[t.jsx("svg",{className:"w-5 h-5 text-gray-400",fill:"none",viewBox:"0 0 24 24",stroke:"currentColor",children:t.jsx("path",{strokeLinecap:"round",strokeLinejoin:"round",strokeWidth:2,d:"M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"})}),t.jsx("span",{className:"text-sm text-gray-500",children:"Upgrade to Enterprise to add your company logo"})]})]}),t.jsxs("div",{className:"pt-4",children:[t.jsx("button",{onClick:q,disabled:S,className:"inline-flex items-center px-6 py-2.5 text-sm font-medium rounded-lg text-white bg-gray-900 hover:bg-gray-800 focus:outline-none disabled:opacity-50 disabled:cursor-not-allowed transition-colors",children:S?"Saving...":"Save Settings"}),N&&t.jsx("p",{className:`mt-2 text-sm ${N.type==="success"?"text-green-600":"text-red-600"}`,children:N.text})]}),t.jsxs("div",{className:"border-t border-gray-100 pt-6",children:[t.jsx("h3",{className:"text-base font-medium text-gray-800 mb-2",children:"Send Report Now"}),t.jsx("p",{className:"text-sm text-gray-500 mb-4",children:"Send an analytics report immediately to the recipients above."}),t.jsxs("div",{className:"flex flex-col items-start",children:[t.jsx("button",{onClick:M,disabled:_,className:`inline-block px-6 py-3 bg-gray-900 text-white rounded-full font-medium hover:bg-gray-800 transition-colors ${_?"opacity-70 cursor-not-allowed":""}`,children:_?"Sending...":"Send Analytics Report Now"}),L&&t.jsx("div",{className:`mt-3 p-3 rounded text-sm ${L.type==="success"?"bg-green-50 text-green-700":"bg-red-50 text-red-700"}`,children:L.text})]})]})]})]}),t.jsxs("div",{className:"bg-white p-6",style:{boxShadow:"0px 5.4px 10.79px 0px rgba(0, 0, 0, 0.03)"},children:[t.jsxs("div",{className:"flex justify-between items-center mb-6",children:[t.jsx("h2",{className:"text-xl font-semibold text-gray-900",children:"Email Preview"}),t.jsxs("div",{className:"flex items-center gap-2",children:[t.jsx("label",{htmlFor:"template-select",className:"text-sm text-gray-600",children:"Template:"}),t.jsxs("select",{id:"template-select",value:y,onChange:s=>F(s.target.value),className:"px-3 py-1.5 border border-gray-300 rounded text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500",children:[t.jsx("option",{value:"classic",children:"Classic"}),t.jsx("option",{value:"minimal",children:"Minimal"}),t.jsx("option",{value:"professional",children:"Professional"})]})]})]}),t.jsx("div",{className:"rounded overflow-hidden bg-white border border-gray-200",style:{height:"600px"},children:E?t.jsx("iframe",{src:E,className:"w-full h-full border-0",title:"Email Preview",sandbox:"allow-same-origin",style:{minHeight:"600px"}}):t.jsx("div",{className:"flex items-center justify-center h-full",children:t.jsx("p",{className:"text-gray-500",children:"Loading email preview..."})})})]})]})})}const c=window.llmagnetReportsData;H({analyticsData:c==null?void 0:c.analyticsData,planData:c==null?void 0:c.planData,isPremium:c==null?void 0:c.isPremium});G("Reports");function X(){var g;const[p,m]=k.useState(!0),[u,n]=k.useState(null),[d,b]=k.useState(null);if(k.useEffect(()=>{try{window.llmagnetReportsData?b(window.llmagnetReportsData):n("Reports data not found.")}catch(w){console.error("Error loading reports data:",w),n("Error loading reports data.")}finally{m(!1)}},[]),p)return t.jsx(I,{});if(u||!d)return t.jsx("div",{className:"p-4 text-red-600",children:u||"Unknown error"});const x=((g=window.wpApiSettings)==null?void 0:g.root)||"",f="llm-analytics/v1";return t.jsx("div",{className:"llms-reports-react-app",style:{position:"relative",backgroundColor:"#F0F0F1"},children:t.jsx(D,{apiRoot:x,apiNamespace:f,isPremium:d.planData.plan_name!=="free"||d.planData.is_trial,planData:d.planData})})}export{X as ReportsApp};
//# sourceMappingURL=reports.js.map
