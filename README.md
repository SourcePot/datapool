# Datapool

Datapool is a versatile modular web application.

## Advantages of a web application in contrast to a desktop application
- Self-hosted and fully open source
- Runs on standard, widely available infrastructure, the web browser is the runtime environment
- The user interface is always up-to-date thanks to the use of HTML as the living standard (less use of JavaScript) and modern web browsers
- Simple interaction with other web services
- Established infrastructures available for data backup
- Rich built-in feature set (calendar, chat, RSS, media player, sensor integration)
- Extensible architecture
- Active development over many years

## Basic features
- Media-/File-Explorer: structured data and file storage based on selectors Group, Folder, Name, EntryId
- DataExplorer: process driven dataflow and dataprocessing
- MediaPlayer: creating and playing video playlists, see https://github.com/SourcePot/mediaplayer
- Calendar: calendar sheet holding single and recurring events which can be connected to the DataExplorer
- Forum and Chat: communication platform for the web application users
- Flexible RSS feed reader
- Remote client interface: connecting remote sensor platforms, see https://github.com/SourcePot/PIclient
- Role-based access control to apps and data: 16 user roles, e.g. web admin, config admin, member, registered, public etc.
- Interfaces: for adding your apps, receivers, transmitters (e.g. https://github.com/SourcePot/sms), processors etc.
- Comprehensive logger

# Use cases
The two typical use cases are process-driven data processing and a content management system. The functionality of complex spreadsheets can alternatively be easily implemented as a process data flow. Easily accessible intermediate results help to maintain an overview and to find and fix problems.

## Example Use Cases in Production
 
1. **Invoice Parsing at Scale**
   - Parsing **1,200+ PDF invoices per month**, consistently, for years
   - Matching invoices with corresponding patent files
   - Generating import files for **UNYCOM** (IP management system)
2. **Multi-Currency Handling**
   - For non-EUR invoices, the actual EUR value is fetched from **SAP**
   - EUR values are appended to UNYCOM cost data
3. **Patent Data Consistency Checks**
   - Datapool is used for consistency validation of patent data

## Process-driven data processing - DataExplorer
- Data sources can be media-files, pdf-documents, spreadsheet-files either uploaded manually or downloaded from an email inbox
- External devices can provide data or files through a client interface
- The result of the processing can be spreadsheet-files, zip-files, emails or SMS-messages
- Data processing can be controlled manually or by trigger derived from values or calendar events
- Processes can be easily designed and adopted via a graphical user interface
- Processes can easily be exported or imported to other systems running Datapool

Data apps use the DataExplorer class `SourcePot\Datapool\Foundation\DataExplorer`. The data explorer provides a blank canvas to create data crunching processes graphically. This is done by adding canvas elements and by configuring their properties. A canvas element is a view of a database table. The database table view applies a selector `Content → Selector` (see the figure below). Features can be added to the canvas element such as *File upload* (e.g. for invoice documents, email etc.), pdf-parser and/or a processor. There is a set of basic processors to e.g. *match*, *map* or *forward* entries. There are also a basic processors to create pdf-documents, to send emails or SMS.

![Canvas element properties](/assets/img/CanvasElementProperties.png "Canvas element properties")

The DataExplorer has two modes: **view** and **edit** The figure below shows how to togle between **view** and **edit** mode. In edit mode each canvas element can be dragged, selected or deleted. To change canvas element properties the canvas element needs to be selected by clicking on the diamond shaped red button of the respective canvas element.

![Data explorer](/assets/img/DataExplorer.png "Data explorer")

## Content management

In general all data and files are stored as entries. An entry consists of a databease table entry and, in some cases, of a linked file stored in a designated filespace on the server. 

The database table entries contain of the following fields (cells);
1. Selector fields: EntryId, Group, Folder, Type and Name, 
2. A content data field: Content,
3. A meta data field: Params,
4. Access control fields: Owner, Write, Read, Privileges and 
5. Various control data fields: Date, Expires, etc.

Multiple entries are presented either as tiles or a table (with one ro per entry). The presentation of a selected entry can be configured as required.

![CMultimedia app](/assets/img/Multimedia.png "Multimedia app")

## External data processing or presentation, e.g. Feeds, Emails, APIs

A RSS feed reader is one of the standard GenericApps of Datapool. Feed sources can be managed under "*Admin → Settings: Source = settings, Group = Feeds*".

![Data explorer](/assets/img/NewsFeed.png "RSS feed reader")

Access to other external data sources such as APIs, remote clients etc. can be added through specific processor classes (implement the Processor-Interface) or receiver classes (implement the Receiver-Interface). Examples for such data sources are RaspberryPis communicating through the *SourcePot\Datapool\Processing\RemoteClient*-class, Emails handled by the *SourcePot\Datapool\Tools\Email-class* or the Open Patent Service connected through the *SourcePot\OPS\ops*-class, 

# Get Started
You need to host the web application through a web server or local host (e.g. your personal computer). The server can be set up on a wide range of systems such as Linux, UNIX, MS Windows. 

## Requirements
This software is designed to run on a web server, i.e. the user interface is the web browser.

The web application requires:
1. a **server** software (e.g. Apache, nginx installed on a web server or local computer), 
2. **PHP 8.2+** and 
3. a **database** (and a database user, which will be used by the web application). 

To run Datapool on your computer as local host, you could install XAMPP Apache + MariaDB + PHP + Perl (see https://www.apachefriends.org/). The following example uses XAMPP as the software environment. This works well as local host on a MS Windows computer or Linux system (e.g. Debian).

Personally, I use Composer to install the web application with all its dependencies and the folder structure. If you like to use Composer you will need to install the software on your computer or server, see https://getcomposer.org/download/ for details.

I tend to install the web application on my personal computer first. This serves as my local backup and can be used for final tests. In a later step, I copy the whole Datapool directory, with the exception of the `../src/setup/` and `../src/filespace/` directories, with all it's files to the web server using FTP (FileZilla).

## Installing the web application
1. Choose your target directory on your web server or your computer and run Composer `composer create-project --no-dev sourcepot/datapool {add your target directory here}`. This will create, among other things, the `../src/www/`-subdirectory, which is the www-root and should be accessible through the network, i.e. by a client web browser. If you use XAMPP, locate the XAMPP directory, e.g. `.../xampp/htdocs/`. Your web applications' directories and files should be located there after successfully running Composer with this target directory.
2. Create a database and a corresponding database user. Set the database collation to **utf8mb4_unicode_ci**.

>[!NOTE]
>It may be that PHP extensions are missing on your system, for example. Composer will exit the script with an exception and tell you the name of the missing extension.

### Example code: adding missing extensions on the local host

This is based on a Debian 12 (bookworm) 64-bit system with a XAMPP installation.

```
sudo apt-get install php-xml php-gd php-zip php-bcmath php-curl   
```

## Connecting the web application with the database
1. Create a database **webpage** and a database user **webpageuser** with the password **password** and limited privileges, for example using MySQL, as follows:
```
CREATE DATABASE webpage;
CREATE USER 'webpageuser'@'localhost' IDENTIFIED BY 'password';
GRANT alter,create,delete,drop,index,insert,select,update ON webpage.* TO 'webpageuser'@'localhost';
FLUSH PRIVILEGES;
```
You need to optimize your database settings to achieve optimal performance.

2. Call the webpage through a web browser. This will create an error message since the database access needs to be set up. You can check the error logs which are located in the `../src/debugging/`-subdirectory. Each error generates a JSON-file containing the error details.
3. Calling the webpage creates the file `../src/setup/Database/connect.json` which contains the database user credentials. Use a text editor to update or match the credentials with the database user credentials.
4. If the database as well as the database user are set up correctly, and the user credentials used by Datapool match the database user, the web application should (when reloaded) show an empty web page with a menu bar at the top and the logger at the bottom of the web browser. 

>[!IMPORTANT]
>Only grant necessary privileges to reduce cyber security risks.

## Create your Admin account for your web application
1. Refresh the webpage. This will create an initial admin user account. 
2. Use the **Login** page to register your own new account.
3. Use the initial admin account to login and change your newly registered own account. Change your own account priviledges from `registered` to `admin` access level (**Admin &rarr; Account**). The initial admin credentials can be found in the `../src/setup/User/initAdminAccount.json` directory. 
4. Delete the initial admin user account.
5. Update the webmaster email address **Admin &rarr; Admin &rarr; Page settings &rarr; EmailWebmaster**. Allways use the &check; button to save changes.

>[!IMPORTANT]
>Remember to ensure security, you need to adjust all file permissions to the minimum necessary access level. Especially if you run the application on a publicly accessible server. Make sure that **only** the `../src/www/`-subdirectory is visible to the public and public write-access must be prohibited.

## Initial adjustments
After you have set up your admin account you should login and update the webmaster email address **Admin &rarr; Admin &rarr; Page settings &rarr; EmailWebmaster**. Always use the &check; button to save changes.

>[!IMPORTANT]
>Displaying entries requires appropriate settings. An error message appears in the logger list, if an entry presentation setting is missing. The settings can be found here: Admin &rarr; Settings Souce: settings, Group: Presentation

If a presentation setting is missing, an error e.g. _Entry presentation setting missing for "SourcePot\Datapool\GenericApps\Family::presentEntry|home"_ appears in the Logger window. _"SourcePot\Datapool\GenericApps\Family::presentEntry|home"_ is equal to the Folder of the missing entry presentation setting. A starting point for a proper setting would be to add _getPreview()_ as "Entry key" as the first rule.

## Upload the basic configuration

In the _“examples”_ directory of this repository, you will find the file _“Basic_settings_dump.zip”_, which contains a possible basic configuration for the web application. The file can be imported into the web application's database under **Admin &rarr; Admin &rarr; Backup, recover, object list &rarr; Recover from file**:

![Browser call flow](/assets/img/upload_configurations.png "Import a dump file")

Any “dump file” can be imported this way, including backups of DataApps.

## Updating the web application with Git
The following steps update an existing installation to a newer release. Run all commands in the root directory of your installation, i.e. the directory containing `composer.json`. Use the operating system user who owns the files. On MS Windows you can use _Git Bash_.

Git does not touch your database credentials, uploaded files, logs or the apps you have created yourself, because they are excluded through `.gitignore`.

### Preparation (only once)
`composer create-project` does not set up a Git repository. Connect your installation with the repository and replace `v4.41.0` with the release **you have currently installed**:
```
git init
git remote add origin https://github.com/SourcePot/datapool.git
git fetch --tags origin
git reset v4.41.0
git status
```
These commands do not change any of your files. `git status` lists the files which differ from the release, e.g. your own logo. If it lists many files you have never changed, you have probably selected the wrong release. In this case repeat `git reset` with a different release.

### Update
1. Read the notes of the new release: https://github.com/SourcePot/datapool/releases
2. Pause the CRON-job which calls `job.php`.
3. Create a backup of the database and of all files. The backup contains credentials, i.e. the target directory must not be publicly accessible. The example uses your home directory, adjust the database name and user:
```
mysqldump --single-transaction --no-tablespaces -u webpageuser -p webpage > ~/datapool_backup.sql
cp -a . ~/datapool_backup
```
4. Check for files you have changed:
```
git status
```
If there are any **modified** files, set your changes aside with `git stash`. Files listed as **untracked**, e.g. `composer.lock`, can be ignored.

5. Load the new release, replace `v4.41.1` with the release you want to install:
```
git fetch --tags origin
git checkout v4.41.1
composer update --no-dev
```
6. If you have used `git stash` in step 4, restore your changes with `git stash pop`.
7. Delete the object list. It will be rebuilt when the web page is called and will then contain any new classes:
```
rm src/setup/objectList.csv
```
8. Open the web page, log in and check the logger as well as the directory `../src/debugging/` for new errors. Then reactivate the CRON-job.

If you copy the web application to your web server using FTP, update your local copy as described above and upload it afterwards with the exception of the `../.git/`, `../src/setup/` and `../src/filespace/` directories. Then delete the file `../src/setup/objectList.csv` on the web server as well.

>[!CAUTION]
>Never run `git clean` with the option `-x` or `-X`. It would delete your credentials, uploaded files and your own apps.

>[!NOTE]
>Apps you have created under **Admin &rarr; Admin &rarr; App management** are copies of a template. They are kept but not updated.

>[!TIP]
>Test the update on a local copy first, before you update a publicly accessible server.

### Going back to the previous release
If the update fails, load the previous release and restore the package versions from your backup. If `git status` lists modified files, use `git stash` before and `git stash pop` afterwards:
```
git checkout v4.41.0
cp ~/datapool_backup/composer.lock .
composer install --no-dev
rm -f src/setup/objectList.csv
```
If entries were changed or damaged, restore the database as well:
```
mysql -u webpageuser -p webpage < ~/datapool_backup.sql
```

# Under the Hood
 
- Built around an **object collection** (`oc`) pattern — PHP class instances wired together at startup via `Root.php`
- Object instantiation order controlled by `objectList.csv`
- Extensible via interfaces for custom apps, processors, receivers, and transmitters
- Processes can be exported/imported between Datapool instances

Datapool is based on an **object collection** `oc`, i.e. a collection of objects instantiated from the PHP-classes of the `../php/` folder. The object collection is created by the constructor of class `../php/Root.php` each time the web application is called by a client e.g. web browser.
`../php/Root.php` provides the collection to all instantiated classes which implement the method `loadOc(array $oc)`. Typically the classes have a private property `oc` which is set/updated by the loadOc method of the class.

The configuration file `../setup/objectList.csv` determines the order of creation of the objects. With the private property `registerVendorClasses` of class `../php/Root.php` vendor classes can be added to the object collection. Otherwise, an instance of a vendor class can (as usual) be created within the source code when required.

## Web page creation
The following flowchart shows the sequence of object instantiations, method calls and content creation. 

![Browser call flow](/assets/img/Browser_call_flow.png "Browser call flow")

Any class which implements the `SourcePot\Datapool\Interfaces\App` interface must provide a run method. The run method defines the app specific menu item, the app visibility and the method adds the app specific web page content. The following figure shows the run method of the calendar app `SourcePot\Datapool\GenericApps\Calendar→run()`. 

![Run method if an app where content is added](/assets/img/run_method.png "Run method if an app where content is added")

# Contributors
- Carsten Wallenhauer: author and maintainer
- [Claude](https://claude.com/claude-code) (AI assistant by Anthropic): code review and bug fixes
