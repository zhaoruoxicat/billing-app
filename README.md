<img width="1112" height="339" alt="Snipaste_2025-10-09_23-07-00" src="https://github.com/user-attachments/assets/851fb224-b2d9-4a76-87cf-ccc145139174" /># 📒 Billing App - 记账软件

一个基于 **PHP 8.4 + MySQL** 的轻量级个人记账软件，支持日常消费、饮品、外卖等多维度记录与统计，提供预算管理、报表分析和邮件提醒功能。界面使用 [Tabler UI](https://github.com/tabler/tabler)，邮件发送基于 [PHPMailer](https://github.com/PHPMailer/PHPMailer)。

## ✨ 功能简介

记账系统主要面向个人使用，支持多维度的消费记录与分析，核心功能包括：

### 1. 账单记录
- **三大消费域**：饮品、外卖、日常消费，分别维护独立的记录表，便于分类管理。  
- **记录字段**：金额、日期、备注、支付方式、平台/渠道等。  
- **标签系统**：支持为账单添加消费标签（如“2025年北京旅行”），方便后续统计和筛选。  
- **附加字段**：支持信用卡账单日/还款日等扩展功能。  

### 2. 消费管理
- **标签管理**：集中管理消费标签，可在录入账单时选择。  
- **渠道/平台管理**：饮品品牌、外卖平台/店铺、日常消费渠道等都可独立管理。  
- **预算管理**：支持月度预算；按类别拆分预算并实时对比实际支出。  

### 3. 报表与分析
- **日报/周报/月报**：自动统计消费次数、总额、均价。  
- **邮件提醒**：可配置 SMTP，定时自动发送日报/月报到指定邮箱。  
- **网页版报表**：在系统内直接查看日报/月报的可视化统计。  

### 4. 用户与安全
- **账号系统**：支持单用户账号密码登录。  
- **多设备免登录**：基于 `user_tokens` 实现长期登录。  
- **受信设备管理**：支持管理受信设备。  
- **两步验证 (2FA)**：支持 TOTP（Google Authenticator、Authy 等）。  

### 5. 系统功能
- **Token 管理**：生成 API Token，用于外部应用调用接口。  
- **数据库备份**：支持一键导出 SQL 备份，自动下载。  
- **访问日志**：记录访问时间、IP、设备信息，可用于统计访客来源。  
- **界面体验**：统一使用 Tabler UI，支持响应式布局与深浅色模式（部分页面黑暗模式适配存在Bug）。  
## 截图展示
<img width="1120" height="944" alt="Snipaste_2025-10-09_23-03-14" src="https://github.com/user-attachments/assets/d8610917-3fdb-407b-b7ab-2cba00f285c9" />
<img width="1116" height="935" alt="Snipaste_2025-10-09_23-03-47" src="https://github.com/user-attachments/assets/b5bb9f09-562b-4302-8fe6-7d84845e99a1" />
<img width="1106" height="937" alt="Snipaste_2025-10-09_23-03-56" src="https://github.com/user-attachments/assets/d96ee26f-257a-48f1-b552-3f885785fc6f" />
<img width="1120" height="687" alt="Snipaste_2025-10-09_23-04-04" src="https://github.com/user-attachments/assets/710ce798-138b-4733-b8a5-bf8801608720" />
<img width="1111" height="816" alt="Snipaste_2025-10-09_23-05-04" src="https://github.com/user-attachments/assets/86fe300a-c5fb-4f39-ae03-bd638ec25e54" />
<img width="1108" height="945" alt="Snipaste_2025-10-09_23-05-19" src="https://github.com/user-attachments/assets/afdafcf3-eea6-4b93-a781-47ff445abe72" />
<img width="1136" height="904" alt="Snipaste_2025-10-09_23-05-27" src="https://github.com/user-attachments/assets/ec59185d-dbfa-4037-8409-1db857a4dd45" />
<img width="1145" height="946" alt="Snipaste_2025-10-09_23-05-36" src="https://github.com/user-attachments/assets/b9fd7b12-13d7-42e2-b1ae-e5fb666459e8" />
<img width="1126" height="935" alt="Snipaste_2025-10-09_23-05-45" src="https://github.com/user-attachments/assets/0038b009-c888-4688-91a6-2c0899a18972" />
<img width="1113" height="535" alt="Snipaste_2025-10-09_23-06-06" src="https://github.com/user-attachments/assets/867fad55-0505-4a3d-bbe1-5f3e60a58132" />
<img width="1127" height="604" alt="Snipaste_2025-10-09_23-06-37" src="https://github.com/user-attachments/assets/7dee174a-9709-4f69-963e-ebd105d71e8f" />
<img width="1112" height="339" alt="Snipaste_2025-10-09_23-07-00" src="https://github.com/user-attachments/assets/699f6450-f929-4e0e-b5f2-23917e5c2461" />
<img width="761" height="306" alt="Snipaste_2025-10-09_23-07-08" src="https://github.com/user-attachments/assets/b8854288-c466-4098-9983-601658b7834e" />
<img width="1105" height="614" alt="Snipaste_2025-10-09_23-07-16" src="https://github.com/user-attachments/assets/822f4ebc-9a92-4d54-8e50-866787df910c" />
<img width="1110" height="631" alt="Snipaste_2025-10-09_23-07-33" src="https://github.com/user-attachments/assets/0abc84ea-8706-4f5b-abd4-72fea628e871" />
<img width="1505" height="577" alt="Snipaste_2025-10-09_23-07-51" src="https://github.com/user-attachments/assets/02a92342-bfd0-4b81-8ec3-902ef8c9f394" />

---
## 📧 邮件发送与自动化

系统支持通过 **SMTP** 发送消费日报 / 月报，以及数据库备份文件。  

### 配置 SMTP
1. 管理员登录系统后台，进入 **邮箱配置** 页面。  
2. 填写 SMTP 服务器、发件邮箱、账号与密码（推荐使用授权码，不要直接使用邮箱主密码）。  

### 自动发送日报 / 月报
- 系统提供专用的 URL 接口，用于触发邮件发送（如日报、月报）。  
- 可在 **宝塔面板 / crontab 定时任务** 中配置，例如每天凌晨 1 点访问一次 URL：
https://yourdomain/send_daily_report.php?token=YOUR_TOKEN

- 月报同理，可以设置在每月 1 号自动执行。 
https://yourdomain/send_last_month_report.php.php?token=YOUR_TOKEN 

### 数据库备份邮件发送
- 系统也提供 **数据库备份发送接口**，访问 URL 即可自动生成数据库备份并发送到指定邮箱：https://yourdomain/backup_and_email.php?token=YOUR_TOKEN
- 备份文件会在发送后自动删除临时文件，不会在服务器残留。  

### 安全说明
- 所有定时任务接口均需要附带 `token` 参数进行权限验证。  
- **Token 管理** 可在后台管理页面生成和启用（需管理员身份并开启两步验证 2FA 才能操作）。  
- 建议定期更换 Token，并避免将 Token 暴露在公共环境中。  
- Token 可随时禁用或删除，一旦失效，相关 URL 将无法访问。  




## 📦 依赖环境

- [PHP 8.4+](https://www.php.net/)  
- [MySQL 8.0+](https://www.mysql.com/)  
- [PHPMailer](https://github.com/PHPMailer/PHPMailer) (LGPL 2.1+)  
- [Tabler UI](https://github.com/tabler/tabler) (MIT)  

## 🛠 安装说明

1. 请先自行准备好 **PHP (≥8.0)** 与 **MySQL (≥8.0)** 环境，并确保已启用 `pdo_mysql` 扩展。  
2. 将项目文件放置到 Web 服务器根目录（如 Nginx/Apache 的站点目录）。  
3. 在浏览器中访问 `http://你的域名/install/install.php`，根据提示填写数据库信息和管理员账号。  
4. 安装完成后会自动生成 `db.php` 配置文件。  
5. 为安全起见，请在安装成功后删除 `install/` 目录。  

## ⚙️ 配置

- **数据库**：安装器会生成 `db.php`，包含数据库连接配置。  
- **SMTP 邮件发送**：通过后台设置页面配置发件邮箱。请勿将真实密码写入仓库。  
- **环境变量**：生产环境推荐使用 `.env` 文件存储敏感信息，并在 `.gitignore` 忽略。  

## 📝 许可证

本项目采用 [MIT License](LICENSE)。  

依赖组件：  
- PHPMailer 使用 [LGPL 2.1+](https://github.com/PHPMailer/PHPMailer/blob/master/LICENSE)  
- Tabler UI 使用 [MIT License](https://github.com/tabler/tabler/blob/dev/LICENSE)  

---

## ⚠️ 特别说明

本程序的代码完全由 **ChatGPT** 协助编写，本人并不具备PHP开发经验。本人开发此程序是因为在市面上下载的记账软件或开源方案等并非完全适合本人使用习惯，因此决定尝试使用ChatGPT开发此程序。  
因此需要提前说明以下几点：

- 部分代码逻辑可能存在缺陷或不够优雅，仅在本人日常使用场景下运行正常；  
- 程序经过几个月的自用逐步修改，部分文件命名不够规范，结构上也可能存在不一致；  
- UI 方面：有些页面的暗色模式适配存在问题，整体界面风格也并未做到完全统一；  
- 程序默认强制使用 **北京时间 (Asia/Shanghai, UTC+8)**，因此在非中国时区环境中可能存在不适用或时间显示错误的问题。  

如果你计划在生产环境中长期使用，请根据自己的实际需求进行代码审查和二次开发。  
欢迎有经验的开发者通过 Issue 或 Pull Request 帮助完善和改进。  

## 🙌 贡献


欢迎提交 Issue 或 Pull Request，一起改进功能和体验。

