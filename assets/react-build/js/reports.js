import{r,j as i,d as R,R as w}from"./index-7cbad279.js";import{T as P}from"./top-bar-bb9f7761.js";function M({apiRoot:n,apiNamespace:l,isPremium:f=!1,planData:c}){const o=c?c.plan_name!=="free"||c.is_trial:f,[p,u]=r.useState(""),[m,g]=r.useState(!1),[h,x]=r.useState(null),[v,j]=r.useState(!1),[k,b]=r.useState(null),[S,N]=r.useState(""),[y,_]=r.useState("classic");r.useEffect(()=>{o&&(async()=>{var a;try{const e=await fetch(`${n}${l}/report-email`,{headers:{"X-WP-Nonce":((a=window.wpApiSettings)==null?void 0:a.nonce)||""}});if(e.ok){const t=await e.json();t.email&&u(t.email),t.template&&_(t.template)}}catch(e){console.error("Error fetching report settings:",e)}})()},[o,n,l]);const z=async()=>{var s;if(!m){g(!0),x(null);try{const a=await fetch(`${n}${l}/report-email`,{method:"POST",headers:{"Content-Type":"application/json","X-WP-Nonce":((s=window.wpApiSettings)==null?void 0:s.nonce)||""},body:JSON.stringify({email:p,template:y})});if(!a.ok)throw new Error(`Error: ${a.status}`);const e=await a.json();e.success?x({type:"success",text:"Report settings saved successfully."}):x({type:"error",text:e.message||"Failed to save settings."})}catch(a){console.error("Error saving report settings:",a),x({type:"error",text:"Failed to save settings. Please try again."})}finally{g(!1),setTimeout(()=>{x(null)},3e3)}}},L=async s=>{var a;_(s);try{await fetch(`${n}${l}/report-email`,{method:"POST",headers:{"Content-Type":"application/json","X-WP-Nonce":((a=window.wpApiSettings)==null?void 0:a.nonce)||""},body:JSON.stringify({email:p,template:s})})}catch(e){console.error("Error saving template:",e)}},T=async()=>{var s;if(!v){j(!0),b(null);try{const a=await fetch(`${n}${l}/send-report`,{method:"POST",headers:{"Content-Type":"application/json","X-WP-Nonce":((s=window.wpApiSettings)==null?void 0:s.nonce)||""}});if(!a.ok)throw new Error(`Error: ${a.status}`);const e=await a.json();e.success?b({type:"success",text:"Analytics report has been sent to your email."}):b({type:"error",text:e.message||"Failed to send analytics report."})}catch(a){console.error("Error sending report:",a),b({type:"error",text:"Failed to send analytics report. Please try again later."})}finally{j(!1),setTimeout(()=>{b(null)},5e3)}}};if(!o)return i.jsxs("div",{className:"wrap",children:[i.jsx("h1",{className:"text-2xl font-semibold text-gray-900 mb-4",children:"Analytics Reports"}),i.jsx("div",{className:"bg-white border border-gray-200 shadow-sm p-6 rounded-md",children:i.jsx("p",{className:"text-gray-600",children:"Analytics Reports is a premium feature. Please upgrade to access this functionality."})})]});const E={site_name:"My Website",week_range:"Jan 15 - Jan 21, 2024",weekly_stats:[{bot_name:"ChatGPT",visits:1250},{bot_name:"Claude",visits:890},{bot_name:"Perplexity",visits:645},{bot_name:"Gemini",visits:432},{bot_name:"Grok",visits:321}],all_time_stats:[{bot_name:"ChatGPT",visits:15230},{bot_name:"Claude",visits:10890},{bot_name:"Perplexity",visits:7645},{bot_name:"Gemini",visits:5432},{bot_name:"Grok",visits:3321}]},A=s=>{const a={classic:e=>`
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
                background-color: #2271b1;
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
              table {
                width: 100%;
                border-collapse: collapse;
                margin: 20px 0;
                background-color: white;
              }
              th, td { padding: 10px; border: 1px solid #ddd; text-align: left; }
              th { background-color: #f5f5f5; font-weight: bold; }
              .bot-name { font-weight: bold; }
              .visits { font-weight: bold; color: #2271b1; }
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
              <h1>LLM Bot Analytics Report</h1>
              <p>${e.site_name} - Week of ${e.week_range}</p>
            </div>
            <div class="summary">
              <h2>Weekly Summary</h2>
              <p>This report shows LLM bot visits to your website during the week of ${e.week_range}.</p>
            </div>
            <h3>Bot Visits for the Week of ${e.week_range}</h3>
            <table>
              <tr><th>Bot Name</th><th>Visits</th></tr>
              ${e.weekly_stats.map(t=>`
                <tr>
                  <td class="bot-name">${t.bot_name}</td>
                  <td class="visits">${t.visits.toLocaleString()}</td>
                </tr>
              `).join("")}
            </table>
            <h3>All-Time Bot Visits</h3>
            <table>
              <tr><th>Bot Name</th><th>Total Visits</th></tr>
              ${e.all_time_stats.map(t=>`
                <tr>
                  <td class="bot-name">${t.bot_name}</td>
                  <td class="visits">${t.visits.toLocaleString()}</td>
                </tr>
              `).join("")}
            </table>
            <div class="footer">
              <p>This is an automated report generated by LLMagnet AI SEO Optimizer.</p>
            </div>
          </body>
        </html>
      `,modern:e=>`
        <!DOCTYPE html>
        <html>
          <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <style>
              * { margin: 0; padding: 0; box-sizing: border-box; }
              body {
                font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
                line-height: 1.6;
                color: #1a1a1a;
                max-width: 600px;
                margin: 0 auto;
                padding: 0;
                background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
              }
              .container {
                background: white;
                margin: 20px;
                border-radius: 12px;
                overflow: hidden;
                box-shadow: 0 10px 40px rgba(0,0,0,0.1);
              }
              .header {
                background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
                color: white;
                padding: 40px 30px;
                text-align: center;
              }
              .header h1 { margin: 0 0 10px 0; font-size: 28px; font-weight: 700; }
              .header p { margin: 0; font-size: 16px; opacity: 0.95; }
              .content { padding: 30px; }
              .summary {
                background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);
                color: white;
                padding: 20px;
                border-radius: 8px;
                margin: 20px 0;
              }
              .summary h2 { margin: 0 0 10px 0; font-size: 20px; }
              .summary p { margin: 0; font-size: 14px; opacity: 0.95; }
              table {
                width: 100%;
                border-collapse: separate;
                border-spacing: 0;
                margin: 25px 0;
                border-radius: 8px;
                overflow: hidden;
                box-shadow: 0 2px 8px rgba(0,0,0,0.1);
              }
              th {
                background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
                color: white;
                padding: 15px;
                text-align: left;
                font-weight: 600;
              }
              td {
                padding: 12px 15px;
                border-bottom: 1px solid #f0f0f0;
                background: white;
              }
              tr:last-child td { border-bottom: none; }
              tr:hover td { background-color: #f8f9ff; }
              .bot-name { font-weight: 600; color: #333; }
              .visits { font-weight: 700; color: #667eea; font-size: 16px; }
              h3 {
                margin: 30px 0 15px 0;
                font-size: 20px;
                color: #333;
                font-weight: 600;
              }
              .footer {
                margin-top: 30px;
                padding-top: 20px;
                border-top: 2px solid #f0f0f0;
                text-align: center;
                font-size: 12px;
                color: #999;
              }
            </style>
          </head>
          <body>
            <div class="container">
              <div class="header">
                <h1>📊 LLM Bot Analytics</h1>
                <p>${e.site_name} • ${e.week_range}</p>
              </div>
              <div class="content">
                <div class="summary">
                  <h2>📈 Weekly Summary</h2>
                  <p>Your website received ${e.weekly_stats.reduce((t,d)=>t+d.visits,0).toLocaleString()} bot visits this week</p>
                </div>
                <h3>Weekly Performance</h3>
                <table>
                  <tr><th>Bot Name</th><th>Visits</th></tr>
                  ${e.weekly_stats.map(t=>`
                    <tr>
                      <td class="bot-name">${t.bot_name}</td>
                      <td class="visits">${t.visits.toLocaleString()}</td>
                    </tr>
                  `).join("")}
                </table>
                <h3>All-Time Statistics</h3>
                <table>
                  <tr><th>Bot Name</th><th>Total Visits</th></tr>
                  ${e.all_time_stats.map(t=>`
                    <tr>
                      <td class="bot-name">${t.bot_name}</td>
                      <td class="visits">${t.visits.toLocaleString()}</td>
                    </tr>
                  `).join("")}
                </table>
                <div class="footer">
                  <p>Generated by LLMagnet AI SEO Optimizer</p>
                </div>
              </div>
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
              <h1>LLM Bot Analytics</h1>
              <p>${e.site_name} • ${e.week_range}</p>
            </div>
            <div class="section">
              <div class="section-title">Weekly Visits</div>
              <table>
                <tr>
                  <th>Bot</th>
                  <th style="text-align: right;">Visits</th>
                </tr>
                ${e.weekly_stats.map(t=>`
                  <tr>
                    <td class="bot-name">${t.bot_name}</td>
                    <td class="visits" style="text-align: right;">${t.visits.toLocaleString()}</td>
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
                ${e.all_time_stats.map(t=>`
                  <tr>
                    <td class="bot-name">${t.bot_name}</td>
                    <td class="visits" style="text-align: right;">${t.visits.toLocaleString()}</td>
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
              <h1>LLM Bot Analytics Report</h1>
              <div class="subtitle">${e.site_name}</div>
            </div>
            <div class="date">Week of ${e.week_range}</div>
            <div class="intro">
              Dear Administrator,<br><br>
              Please find below the comprehensive analytics report for LLM bot visits to your website. This report covers both weekly performance metrics and cumulative all-time statistics.
            </div>
            <div class="report-section">
              <h2>Weekly Performance Metrics</h2>
              <table>
                <tr>
                  <th>Bot Name</th>
                  <th style="text-align: right;">Visits</th>
                </tr>
                ${e.weekly_stats.map(t=>`
                  <tr>
                    <td class="bot-name">${t.bot_name}</td>
                    <td class="visits" style="text-align: right;">${t.visits.toLocaleString()}</td>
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
                ${e.all_time_stats.map(t=>`
                  <tr>
                    <td class="bot-name">${t.bot_name}</td>
                    <td class="visits" style="text-align: right;">${t.visits.toLocaleString()}</td>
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
      `,colorful:e=>`
        <!DOCTYPE html>
        <html>
          <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <style>
              * { margin: 0; padding: 0; box-sizing: border-box; }
              body {
                font-family: "Comic Sans MS", "Trebuchet MS", sans-serif;
                line-height: 1.6;
                color: #333;
                max-width: 600px;
                margin: 0 auto;
                padding: 20px;
                background: linear-gradient(45deg, #ff6b6b, #4ecdc4, #45b7d1, #f9ca24);
                background-size: 400% 400%;
                animation: gradient 15s ease infinite;
              }
              @keyframes gradient {
                0% { background-position: 0% 50%; }
                50% { background-position: 100% 50%; }
                100% { background-position: 0% 50%; }
              }
              .container {
                background: white;
                border-radius: 20px;
                padding: 30px;
                box-shadow: 0 10px 30px rgba(0,0,0,0.2);
              }
              .header {
                text-align: center;
                margin-bottom: 30px;
                padding: 20px;
                background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
                border-radius: 15px;
                color: white;
              }
              .header h1 {
                font-size: 32px;
                margin-bottom: 10px;
                text-shadow: 2px 2px 4px rgba(0,0,0,0.2);
              }
              .header p {
                font-size: 16px;
                opacity: 0.95;
              }
              .stats-grid {
                display: grid;
                grid-template-columns: repeat(2, 1fr);
                gap: 15px;
                margin: 25px 0;
              }
              .stat-card {
                background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);
                padding: 20px;
                border-radius: 12px;
                color: white;
                text-align: center;
                box-shadow: 0 4px 15px rgba(0,0,0,0.1);
              }
              .stat-card:nth-child(2) {
                background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);
              }
              .stat-card:nth-child(3) {
                background: linear-gradient(135deg, #43e97b 0%, #38f9d7 100%);
              }
              .stat-card:nth-child(4) {
                background: linear-gradient(135deg, #fa709a 0%, #fee140 100%);
              }
              .stat-value {
                font-size: 28px;
                font-weight: bold;
                margin-bottom: 5px;
              }
              .stat-label {
                font-size: 12px;
                opacity: 0.9;
                text-transform: uppercase;
              }
              table {
                width: 100%;
                border-collapse: separate;
                border-spacing: 0;
                margin: 25px 0;
                border-radius: 12px;
                overflow: hidden;
                box-shadow: 0 4px 15px rgba(0,0,0,0.1);
              }
              th {
                background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
                color: white;
                padding: 15px;
                text-align: left;
                font-weight: 600;
              }
              td {
                padding: 12px 15px;
                background: white;
                border-bottom: 2px solid #f0f0f0;
              }
              tr:last-child td { border-bottom: none; }
              tr:nth-child(even) td {
                background: #f8f9ff;
              }
              .bot-name {
                font-weight: 600;
                color: #333;
              }
              .visits {
                font-weight: 700;
                color: #667eea;
                font-size: 18px;
              }
              h3 {
                margin: 30px 0 15px 0;
                font-size: 22px;
                color: #333;
                text-align: center;
              }
              .footer {
                margin-top: 30px;
                padding: 20px;
                background: linear-gradient(135deg, #fa709a 0%, #fee140 100%);
                border-radius: 12px;
                text-align: center;
                color: white;
                font-size: 14px;
                font-weight: 600;
              }
            </style>
          </head>
          <body>
            <div class="container">
              <div class="header">
                <h1>🎉 LLM Bot Analytics 🎉</h1>
                <p>${e.site_name} • ${e.week_range}</p>
              </div>
              <div class="stats-grid">
                <div class="stat-card">
                  <div class="stat-value">${e.weekly_stats.reduce((t,d)=>t+d.visits,0).toLocaleString()}</div>
                  <div class="stat-label">Weekly Visits</div>
                </div>
                <div class="stat-card">
                  <div class="stat-value">${e.all_time_stats.reduce((t,d)=>t+d.visits,0).toLocaleString()}</div>
                  <div class="stat-label">All-Time Total</div>
                </div>
                <div class="stat-card">
                  <div class="stat-value">${e.weekly_stats.length}</div>
                  <div class="stat-label">Active Bots</div>
                </div>
                <div class="stat-card">
                  <div class="stat-value">${Math.round(e.weekly_stats.reduce((t,d)=>t+d.visits,0)/7)}</div>
                  <div class="stat-label">Avg Daily</div>
                </div>
              </div>
              <h3>📊 Weekly Breakdown</h3>
              <table>
                <tr><th>Bot Name</th><th>Visits</th></tr>
                ${e.weekly_stats.map(t=>`
                  <tr>
                    <td class="bot-name">${t.bot_name}</td>
                    <td class="visits">${t.visits.toLocaleString()}</td>
                  </tr>
                `).join("")}
              </table>
              <h3>🏆 All-Time Champions</h3>
              <table>
                <tr><th>Bot Name</th><th>Total Visits</th></tr>
                ${e.all_time_stats.map(t=>`
                  <tr>
                    <td class="bot-name">${t.bot_name}</td>
                    <td class="visits">${t.visits.toLocaleString()}</td>
                  </tr>
                `).join("")}
              </table>
              <div class="footer">
                ✨ Powered by LLMagnet AI SEO Optimizer ✨
              </div>
            </div>
          </body>
        </html>
      `};return a[s]||a.classic};return r.useEffect(()=>{const a=A(y)(E),e=new Blob([a],{type:"text/html"}),t=URL.createObjectURL(e);return N(t),()=>{URL.revokeObjectURL(t)}},[y]),i.jsxs("div",{className:"wrap",children:[i.jsx("h1",{className:"text-2xl font-semibold text-gray-900 mb-4",children:"Analytics Reports"}),i.jsxs("div",{className:"grid grid-cols-1 lg:grid-cols-2 gap-6",children:[i.jsxs("div",{className:"bg-white border border-gray-200 shadow-sm p-6 rounded-md",children:[i.jsx("h2",{className:"text-lg font-medium mb-4",children:"Email Report Settings"}),i.jsxs("div",{className:"flex flex-col gap-4",children:[i.jsxs("div",{children:[i.jsx("label",{htmlFor:"report-email",className:"block text-sm font-medium text-gray-700 mb-1",children:"Report Email Address"}),i.jsxs("div",{className:"flex gap-2",children:[i.jsx("input",{id:"report-email",type:"email",value:p,onChange:s=>u(s.target.value),className:"flex-1 px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-blue-500 focus:border-blue-500 sm:text-sm",placeholder:"admin@example.com"}),i.jsx("button",{onClick:z,disabled:m,className:"inline-flex items-center px-3 py-2 border border-transparent text-sm leading-4 font-medium rounded-md shadow-sm text-white bg-green-600 hover:bg-green-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-green-500 disabled:opacity-50 disabled:cursor-not-allowed",children:m?"Saving...":"Save"})]}),h&&i.jsx("p",{className:`mt-1 text-xs ${h.type==="success"?"text-green-600":"text-red-600"}`,children:h.text})]}),i.jsxs("div",{className:"border-t border-gray-200 pt-4",children:[i.jsx("h3",{className:"text-md font-medium mb-2",children:"Send Report"}),i.jsx("p",{className:"text-sm text-gray-600 mb-4",children:"Send an analytics report immediately to the email address above."}),i.jsxs("div",{className:"flex flex-col items-start",children:[i.jsx("button",{onClick:T,disabled:v,className:`inline-block px-4 py-2 bg-blue-600 text-white rounded hover:bg-blue-700 transition-colors ${v?"opacity-70 cursor-not-allowed":""}`,children:v?"Sending...":"Send Analytics Report Now"}),k&&i.jsx("div",{className:`mt-2 p-2 rounded text-sm ${k.type==="success"?"bg-green-100 text-green-800":"bg-red-100 text-red-800"}`,children:k.text})]})]})]})]}),i.jsxs("div",{className:"bg-white border border-gray-200 shadow-sm p-6 rounded-md",children:[i.jsxs("div",{className:"flex justify-between items-center mb-4",children:[i.jsx("h2",{className:"text-lg font-medium",children:"Email Preview"}),i.jsxs("div",{className:"flex items-center gap-2",children:[i.jsx("label",{htmlFor:"template-select",className:"text-sm text-gray-600",children:"Template:"}),i.jsxs("select",{id:"template-select",value:y,onChange:s=>L(s.target.value),className:"px-3 py-1.5 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500",children:[i.jsx("option",{value:"classic",children:"Classic"}),i.jsx("option",{value:"modern",children:"Modern"}),i.jsx("option",{value:"minimal",children:"Minimal"}),i.jsx("option",{value:"professional",children:"Professional"}),i.jsx("option",{value:"colorful",children:"Colorful"})]})]})]}),i.jsx("div",{className:"border border-gray-300 rounded-lg overflow-hidden bg-gray-50",style:{height:"600px"},children:S?i.jsx("iframe",{src:S,className:"w-full h-full border-0",title:"Email Preview",sandbox:"allow-same-origin",style:{minHeight:"600px"}}):i.jsx("div",{className:"flex items-center justify-center h-full",children:i.jsx("p",{className:"text-gray-500",children:"Loading email preview..."})})})]})]})]})}function B(){var g;const[n,l]=w.useState(!0),[f,c]=w.useState(null),[o,p]=w.useState(null);if(w.useEffect(()=>{try{window.llmagnetReportsData?p(window.llmagnetReportsData):c("Reports data not found.")}catch(h){console.error("Error loading reports data:",h),c("Error loading reports data.")}finally{l(!1)}},[]),n)return i.jsx("div",{className:"p-4",children:"Loading reports..."});if(f||!o)return i.jsx("div",{className:"p-4 text-red-600",children:f||"Unknown error"});const u=((g=window.wpApiSettings)==null?void 0:g.root)||"",m="llm-analytics/v1";return i.jsxs("div",{className:"llms-reports-react-app",style:{position:"relative",paddingTop:"58px"},children:[i.jsx(P,{planData:o.planData,pluginUrl:o.pluginUrl}),i.jsx(M,{apiRoot:u,apiNamespace:m,isPremium:o.planData.plan_name!=="free"||o.planData.is_trial,planData:o.planData})]})}const $=document.getElementById("llms-reports-app");$&&R.createRoot($).render(i.jsx(B,{}));
//# sourceMappingURL=reports.js.map
